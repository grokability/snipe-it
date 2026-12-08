<?php

use App\Livewire\Importer;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

/**
 * Write a minimal CSV file at the imports path an Import record points
 * to, so selectFile()'s file-existence guard passes. The guard was added
 * to block the wizard when a demo-seeded Import references a file that
 * was deleted outside Snipe-IT (e.g. by git clean). Tests that seed
 * factory Imports without a real file need to plant one here to exercise
 * the code path beyond the guard.
 */
function writeFakeImportFile(Import $import, string $csvBody = "a,b,c\n1,2,3\n"): void
{
    Storage::put('private_uploads/imports/'.$import->file_path, $csvBody);

    $path = config('app.private_uploads').'/imports/'.$import->file_path;
    file_put_contents($path, $csvBody);
    test()->fakeImportPaths = [...test()->fakeImportPaths, $path];
}

beforeEach(function () {
    /** @var array<int, string> */
    $this->fakeImportPaths = [];
});

afterEach(function () {
    foreach ($this->fakeImportPaths as $path) {
        @unlink($path);
    }
});

test('renders successfully', function () {
    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->assertStatus(200);
});

test('requires permission', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(Importer::class)
        ->assertStatus(403);
});

test('bulk deletes owned imports', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $imports = Import::factory()->count(3)->create(['created_by' => $user->id]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->set('selectedIds', $imports->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->call('bulkDestroy')
        ->assertSet('message_type', 'success');

    foreach ($imports as $import) {
        $this->assertDatabaseMissing('imports', ['id' => $import->id]);
    }
});

test('bulk destroy skips imports the caller does not own', function () {
    Storage::fake();
    $me = User::factory()->canImport()->create();
    $someoneElse = User::factory()->canImport()->create();

    $mine = Import::factory()->create(['created_by' => $me->id]);
    $theirs = Import::factory()->create(['created_by' => $someoneElse->id]);

    Livewire::actingAs($me)
        ->test(Importer::class)
        ->set('selectedIds', [(string) $mine->id, (string) $theirs->id])
        ->call('bulkDestroy')
        ->assertSet('message_type', 'success');

    $this->assertDatabaseMissing('imports', ['id' => $mine->id]);
    $this->assertDatabaseHas('imports', ['id' => $theirs->id]);
});

test('bulk destroy all denied produces error message', function () {
    Storage::fake();
    $me = User::factory()->canImport()->create();
    $someoneElse = User::factory()->canImport()->create();

    $theirs = Import::factory()->count(2)->create(['created_by' => $someoneElse->id]);

    Livewire::actingAs($me)
        ->test(Importer::class)
        ->set('selectedIds', $theirs->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->call('bulkDestroy')
        ->assertSet('message_type', 'danger');

    // Neither import was deleted.
    foreach ($theirs as $import) {
        $this->assertDatabaseHas('imports', ['id' => $import->id]);
    }
});

test('superuser can bulk delete anyone elses imports', function () {
    Storage::fake();
    $superuser = User::factory()->superuser()->create();
    $owner = User::factory()->canImport()->create();
    $imports = Import::factory()->count(2)->create(['created_by' => $owner->id]);

    Livewire::actingAs($superuser)
        ->test(Importer::class)
        ->set('selectedIds', $imports->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->call('bulkDestroy')
        ->assertSet('message_type', 'success');

    foreach ($imports as $import) {
        $this->assertDatabaseMissing('imports', ['id' => $import->id]);
    }
});

test('bulk destroy with no selection does nothing', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    Import::factory()->create(['created_by' => $user->id]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('bulkDestroy')
        ->assertSet('message', null);

    $this->assertDatabaseCount('imports', 1);
});

test('files paginate by per page', function () {
    $user = User::factory()->canImport()->create();
    Import::factory()->count(30)->create(['created_by' => $user->id]);

    $component = Livewire::actingAs($user)->test(Importer::class);

    // Default $perPage = 25; 30 imports means 25 on page 1, 5 on page 2.
    expect($component->instance()->files->items())->toHaveCount(25);
    expect($component->instance()->files->total())->toBe(30);
    expect($component->instance()->files->hasPages())->toBeTrue();
});

test('select all selects only current page deletable rows', function () {
    $me = User::factory()->canImport()->create();
    $someoneElse = User::factory()->canImport()->create();

    // 5 mine + 3 theirs = 8 imports on page 1 (fits under the 25 default).
    $mine = Import::factory()->count(5)->create(['created_by' => $me->id]);
    Import::factory()->count(3)->create(['created_by' => $someoneElse->id]);

    $component = Livewire::actingAs($me)
        ->test(Importer::class)
        ->set('selectAll', true);

    // Only the 5 the caller can delete are picked up.
    $selected = $component->get('selectedIds');
    expect($selected)->toHaveCount(5);
    expect(collect($selected)->map(fn ($id) => (int) $id)->sort()->values()->all())->toEqual($mine->pluck('id')->sort()->values()->all());
});

test('changing page clears selection', function () {
    $user = User::factory()->canImport()->create();
    Import::factory()->count(30)->create(['created_by' => $user->id]);

    $component = Livewire::actingAs($user)
        ->test(Importer::class)
        ->set('selectAll', true);

    expect($component->get('selectedIds'))->not->toBeEmpty();

    // Livewire's WithPagination exposes a setPage() method; calling it
    // triggers the updatedPage hook where we clear selection.
    $component->call('setPage', 2);

    expect($component->get('selectedIds'))->toBe([]);
    expect($component->get('selectAll'))->toBeFalse();
});

/**
 * Security regression pin. Before the fix in Importer::files, a
 * non-superuser with the import permission could see every other
 * user's uploaded CSV in the file list (created_by scoping was
 * absent, matching the API's per-owner filter was not applied).
 */
test('file list excludes imports owned by other users', function () {
    Storage::fake();
    $me = User::factory()->canImport()->create();
    $someoneElse = User::factory()->canImport()->create();

    $mine = Import::factory()->count(2)->create(['created_by' => $me->id]);
    $theirs = Import::factory()->count(3)->create(['created_by' => $someoneElse->id]);

    $files = Livewire::actingAs($me)
        ->test(Importer::class)
        ->get('files');

    $visibleIds = collect($files->items())->pluck('id')->all();
    sort($visibleIds);

    $expected = $mine->pluck('id')->sort()->values()->all();

    expect($visibleIds)->toBe($expected, 'File list must only include imports owned by the caller');
    foreach ($theirs as $import) {
        expect($visibleIds)->not->toContain($import->id);
    }
});

/**
 * Security regression pin. Before the fix in Importer::activeFile,
 * selectFile($id) would populate headerRow / typeOfImport /
 * field_map from ANY Import record, even one owned by another user.
 * With the owner scope in place, activeFile returns null for a
 * cross-user id and selectFile's "file not found" branch fires
 * without ever reading the target's preview state.
 */
test('selecting another users import does not leak preview', function () {
    Storage::fake();
    $me = User::factory()->canImport()->create();
    $someoneElse = User::factory()->canImport()->create();

    $theirImport = Import::factory()->create([
        'created_by' => $someoneElse->id,
        'header_row' => ['sensitive_column'],
        'import_type' => 'asset',
    ]);

    Livewire::actingAs($me)
        ->test(Importer::class)
        ->call('selectFile', $theirImport->id)
        ->assertSet('headerRow', [])
        ->assertSet('typeOfImport', null)
        ->assertSet('message_type', 'danger');
});

/**
 * Positive-path sanity: the owner still sees + selects their own imports.
 */
test('owner can still select their own import', function () {
    Storage::fake();
    $me = User::factory()->canImport()->create();

    $mine = Import::factory()->create([
        'created_by' => $me->id,
        'header_row' => ['my_column'],
        'import_type' => 'asset',
    ]);
    writeFakeImportFile($mine, "my_column\nvalue\n");

    Livewire::actingAs($me)
        ->test(Importer::class)
        ->call('selectFile', $mine->id)
        ->assertSet('headerRow', ['my_column'])
        ->assertSet('typeOfImport', 'asset');
});

/**
 * Superusers keep the cross-user visibility they've always had.
 */
test('superuser sees all imports', function () {
    Storage::fake();
    $superuser = User::factory()->superuser()->create();
    $someoneElse = User::factory()->canImport()->create();

    $theirs = Import::factory()->count(2)->create(['created_by' => $someoneElse->id]);

    $files = Livewire::actingAs($superuser)
        ->test(Importer::class)
        ->get('files');

    $visibleIds = collect($files->items())->pluck('id')->all();
    foreach ($theirs as $import) {
        expect($visibleIds)->toContain($import->id);
    }
});

test('selecting a file dispatches open import modal event', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => ['asset tag'],
    ]);
    writeFakeImportFile($import, "asset tag\nAH-1\n");

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->assertDispatched('open-import-modal');
});

test('selecting a file populates row count from csv', function () {
    $user = User::factory()->canImport()->create();

    $csv = "asset tag,name,email,checkout date\n"
        ."AH-1,alice,,2025-01-01\n"
        ."AH-2,bob,,2025-01-02\n"
        ."AH-3,carol,,2025-01-03\n";

    $filename = 'row-count-'.uniqid().'.csv';
    file_put_contents(config('app.private_uploads').'/imports/'.$filename, $csv);

    try {
        $import = Import::factory()->create([
            'created_by' => $user->id,
            'file_path' => $filename,
            'header_row' => ['asset tag', 'name', 'email', 'checkout date'],
            'first_row' => ['AH-1', 'alice', '', '2025-01-01'],
        ]);

        Livewire::actingAs($user)
            ->test(Importer::class)
            ->call('selectFile', $import->id)
            ->assertSet('activeFileRowCount', 3);
    } finally {
        @unlink(config('app.private_uploads').'/imports/'.$filename);
    }
});

test('row count is zero when csv file is missing from disk', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'file_path' => 'never-existed-'.uniqid().'.csv',
        'header_row' => ['asset tag'],
    ]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->assertSet('activeFileRowCount', 0);
});

/**
 * Regression for Rollbar: selectFile() foreach()-on-null when the Import
 * row was persisted with header_row = null (legacy imports, or a background
 * job that never wrote the column). Previously exploded with
 * "foreach() argument must be of type array|object, null given" at the
 * headerRow loop. The guard now short-circuits with a translated error.
 */
test('selecting a file with null header row shows error and does not crash', function () {
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => null,
    ]);
    writeFakeImportFile($import, "asset tag\nAH-1\n");

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->assertSet('message_type', 'danger')
        ->assertSet('message', trans('admin/hardware/message.import.header_row_missing'));
});

test('next step from type selection advances when type is set', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => ['asset tag'],
    ]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->assertSet('wizardStep', 1)
        ->set('typeOfImport', 'user')
        ->call('nextStep')
        ->assertSet('wizardStep', 2);
});

test('next step blocks when no type is selected', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => ['asset tag'],
    ]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->set('typeOfImport', '')
        ->call('nextStep')
        ->assertSet('wizardStep', 1)
        ->assertSet('statusType', 'error');
});

test('previous step walks backwards', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => ['asset tag'],
    ]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->set('typeOfImport', 'user')
        ->call('nextStep') // step 2
        ->call('previousStep')
        ->assertSet('wizardStep', 1);
});

test('next step from mapping blocks when required field is unmapped', function () {
    Storage::fake();
    $user = User::factory()->canImport()->create();

    // User import requires first_name (per User::$rules); leave field_map
    // pointing at nothing useful so the required check fires.
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => ['Some Column', 'Another Column'],
    ]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->set('typeOfImport', 'user')
        ->call('nextStep') // -> step 2
        ->set('field_map', [null, null]) // nothing mapped
        ->call('nextStep') // should block
        ->assertSet('wizardStep', 2)
        ->assertSet('statusType', 'error');
});

test('mapping step renders every csv header even when auto map finds no match', function () {
    // Reporter feedback on #19450 (swift2512 / Dewi4nt): the wizard
    // was silently omitting CSV columns whose headers didn't hit an
    // auto-match or an alias, which left users with no way to
    // hand-map them. Every header should show up in the mapping list
    // - matched ones with the target pre-selected, unmatched ones
    // defaulting to "Do not import" (rendered as an empty-value
    // option) with the dropdown available.
    Storage::fake();
    $user = User::factory()->canImport()->create();

    $import = Import::factory()->create([
        'created_by' => $user->id,
        'header_row' => ['Asset Tag', 'lorem ipsum column'],
        'first_row' => ['ASSET-001', 'whatever'],
        'import_type' => 'asset',
    ]);
    writeFakeImportFile($import, "Asset Tag,lorem ipsum column\nASSET-001,whatever\n");

    $component = Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->set('typeOfImport', 'asset');

    // Both header positions are represented in field_map. Index 0 is
    // the auto-matched target key, index 1 is null (auto-unmapped -
    // the user picks from the dropdown in the UI).
    $fieldMap = $component->get('field_map');
    expect($fieldMap)->toHaveCount(2, 'field_map should hold one entry per CSV header, matched or not.');
    expect($fieldMap[0])->toBe('asset_tag');
    expect($fieldMap[1])->toBeNull();

    // The unmapped header's raw text is rendered in the mapping list.
    $component->call('nextStep')
        ->assertSet('wizardStep', 2)
        ->assertSee('lorem ipsum column')
        ->assertSee('Asset Tag');
});

test('next step from mapping advances when required fields are mapped', function () {
    $user = User::factory()->canImport()->create();

    $csv = "First Name,Username\nAlice,alice\nBob,bob\n";
    $filename = 'wiz-'.uniqid().'.csv';
    file_put_contents(config('app.private_uploads').'/imports/'.$filename, $csv);

    try {
        $import = Import::factory()->create([
            'created_by' => $user->id,
            'file_path' => $filename,
            'header_row' => ['First Name', 'Username'],
            'first_row' => ['Alice', 'alice'],
        ]);

        Livewire::actingAs($user)
            ->test(Importer::class)
            ->call('selectFile', $import->id)
            ->set('typeOfImport', 'user')
            ->call('nextStep') // -> step 2
            ->set('field_map', ['first_name', 'username'])
            ->call('nextStep') // -> step 3
            ->assertSet('wizardStep', 3)
            ->assertCount('previewRows', 2);
    } finally {
        @unlink(config('app.private_uploads').'/imports/'.$filename);
    }
});

test('asset history required fields are hardcoded not from model', function () {
    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->tap(function ($c) {
            expect($c->instance()->requiredForType('assetHistory'))->toEqual(['asset_tag', 'full_name', 'checkout_date']);
        });
});

test('user required fields derived from user model rules', function () {
    // User::$rules requires first_name; requiredForType('user') should
    // include it even though we didn't hardcode it.
    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->tap(function ($c) {
            $required = $c->instance()->requiredForType('user');
            expect($required)->toContain('first_name');
        });
});

test('license required fields do not include seats', function () {
    // Regression for #19467 follow-up. License::$rules requires seats
    // for the create path, but a seat-assignment import (matching an
    // existing license) does not use seats. The wizard cannot know
    // per-row whether the caller intends create or update, so it must
    // not enforce seats at wizard level. Per-row server-side validation
    // still enforces seats on License::save() for genuine creates.
    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->tap(function ($c) {
            $required = $c->instance()->requiredForType('license');
            $this->assertNotContains(
                'seats',
                $required,
                'Seats should not be flagged as required at the wizard level for license imports.',
            );
            $this->assertContains('item_name', $required, 'item_name should still be required at the wizard level for license imports.');
        });
});

test('asset required fields do not include custom fields required in some fieldsets only', function () {
    // Regression for #19468. A CSV of assets can span multiple asset
    // models with different fieldsets. A custom field required in one
    // fieldset but not in another (or not attached to another) must not
    // be flagged as required at the wizard level, because rows destined
    // for the other fieldset don't need it. Per-asset server-side
    // validation on Asset::save() enforces the correct rule at save-time.
    $customField = CustomField::factory()->create(['name' => 'Priority']);

    $laptopFieldset = CustomFieldset::factory()->create();
    $laptopFieldset->fields()->attach($customField, ['required' => 1, 'order' => 1]);

    // Second fieldset that does NOT include the custom field at all.
    CustomFieldset::factory()->create();

    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->tap(function ($c) use ($customField) {
            $required = $c->instance()->requiredForType('asset');
            $this->assertNotContains(
                $customField->db_column_name(),
                $required,
                'Custom field required in only some fieldsets should not be flagged as required at the wizard level.',
            );
        });
});

test('next step auto maps fields even when type was preselected', function () {
    // Regression: updatingTypeOfImport only fires on wire-model changes.
    // When selectFile programmatically assigns import_type, the auto-map
    // never runs and users land on step 2 with an all-null field_map.
    // nextStep() 1->2 now re-runs the auto-map so headers still bind.
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'import_type' => 'user',
        'header_row' => ['First Name', 'Username', 'Email'],
    ]);
    writeFakeImportFile($import, "First Name,Username,Email\nAlice,alice,alice@example.com\n");

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->call('nextStep')
        ->tap(function ($c) {
            $map = $c->get('field_map');
            expect($map)->toContain('first_name');
            expect($map)->toContain('username');
            expect($map)->toContain('email');
        });
});

test('auto map handles underscore style headers', function () {
    // Regression: CSV column "asset_tag" (underscore) should still bind
    // to the asset_tag target field, even though the target's display
    // label is "Asset Tag" (with a space).
    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create([
        'created_by' => $user->id,
        'import_type' => 'asset',
        'header_row' => ['asset_tag', 'serial_number', 'purchase_cost'],
    ]);
    writeFakeImportFile($import, "asset_tag,serial_number,purchase_cost\nAH-1,ser-1,100\n");

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('selectFile', $import->id)
        ->call('nextStep')
        ->tap(function ($c) {
            $map = $c->get('field_map');
            expect($map)->toContain('asset_tag');
            expect($map)->toContain('serial');
            expect($map)->toContain('purchase_cost');
        });
});

test('demo mode blocks start processing for non superadmin', function () {
    // With lock_passwords set the Process button on the wizard is
    // disabled in the blade, but a hand-crafted Livewire call would
    // still fire the action - guard it server-side so the modal can't
    // flip into processing mode either. Superadmins bypass this gate
    // in demo mode so the seeded demo imports can actually be run.
    config(['app.lock_passwords' => true]);

    $user = User::factory()->canImport()->create();

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('startProcessing')
        ->assertSet('processing', false)
        ->assertSet('message_type', 'danger');
});

test('demo mode allows start processing for superadmin', function () {
    config(['app.lock_passwords' => true]);

    $user = User::factory()->canImport()->superuser()->create();
    $file = Import::factory()->create();

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->set('activeFileId', $file->id)
        ->call('startProcessing')
        ->assertSet('processing', true);
});

test('demo mode blocks destroy', function () {
    config(['app.lock_passwords' => true]);

    Storage::fake();
    $user = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $user->id]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->call('destroy', $import->id)
        ->assertSet('message_type', 'danger');

    $this->assertDatabaseHas('imports', ['id' => $import->id]);
});

test('demo mode blocks bulk destroy', function () {
    config(['app.lock_passwords' => true]);

    Storage::fake();
    $user = User::factory()->canImport()->create();
    $imports = Import::factory()->count(2)->create(['created_by' => $user->id]);

    Livewire::actingAs($user)
        ->test(Importer::class)
        ->set('selectedIds', $imports->pluck('id')->map(fn ($id) => (string) $id)->all())
        ->call('bulkDestroy')
        ->assertSet('message_type', 'danger');

    foreach ($imports as $import) {
        $this->assertDatabaseHas('imports', ['id' => $import->id]);
    }
});

test('asset model required field uses name key not item name', function () {
    // Regression: earlier iteration of required_field_model_map
    // pointed assetModel at 'item_name' but AssetModel's mapping
    // dropdown uses 'name' as the option value. Result was that the
    // dropdown never lit up as required for a mapped Name column.
    Livewire::actingAs(User::factory()->canImport()->create())
        ->test(Importer::class)
        ->tap(function ($c) {
            $required = $c->instance()->requiredForType('assetModel');
            expect($required)->toContain('name');
            expect($required)->not->toContain('item_name');
        });
});

test('sliced import processes only the requested slice', function () {
    $actor = User::factory()->canImport()->superuser()->create();

    // 5-row CSV, slice size 2 starting at offset 1: should touch rows
    // 2 and 3 only. Rows 0, 1 (offset 0), and 4 (past offset+limit)
    // should be untouched.
    $csv = "First Name,Username\n"
        ."alice,alice.slice\n"
        ."bob,bob.slice\n"
        ."carol,carol.slice\n"
        ."dave,dave.slice\n"
        ."eve,eve.slice\n";

    $filename = 'slice-'.uniqid().'.csv';
    file_put_contents(config('app.private_uploads').'/imports/'.$filename, $csv);

    try {
        $import = \App\Models\Import::factory()->create([
            'created_by' => $actor->id,
            'file_path' => $filename,
            'import_type' => 'user',
            'header_row' => ['First Name', 'Username'],
            'first_row' => ['alice', 'alice.slice'],
        ]);

        $this->actingAsForApi($actor);
        $this->postJson(
            route('api.imports.importFile', ['import' => $import->id]),
            [
                'import-type' => 'user',
                'import' => $import->id,
                'offset' => 1,
                'limit' => 2,
            ],
        )->assertOk();

        $this->assertDatabaseMissing('users', ['username' => 'alice.slice']);
        $this->assertDatabaseHas('users', ['username' => 'bob.slice']);
        $this->assertDatabaseHas('users', ['username' => 'carol.slice']);
        $this->assertDatabaseMissing('users', ['username' => 'dave.slice']);
        $this->assertDatabaseMissing('users', ['username' => 'eve.slice']);
    } finally {
        @unlink(config('app.private_uploads').'/imports/'.$filename);
    }
});

test('all slices together reach every row', function () {
    $actor = User::factory()->canImport()->superuser()->create();

    $csv = "First Name,Username\n"
        ."alice,alice.all\n"
        ."bob,bob.all\n"
        ."carol,carol.all\n"
        ."dave,dave.all\n";

    $filename = 'sliceall-'.uniqid().'.csv';
    file_put_contents(config('app.private_uploads').'/imports/'.$filename, $csv);

    try {
        $import = \App\Models\Import::factory()->create([
            'created_by' => $actor->id,
            'file_path' => $filename,
            'import_type' => 'user',
            'header_row' => ['First Name', 'Username'],
            'first_row' => ['alice', 'alice.all'],
        ]);

        $this->actingAsForApi($actor);

        // Two slices of 2 rows each.
        foreach ([0, 2] as $offset) {
            $this->postJson(
                route('api.imports.importFile', ['import' => $import->id]),
                [
                    'import-type' => 'user',
                    'import' => $import->id,
                    'offset' => $offset,
                    'limit' => 2,
                ],
            )->assertOk();
        }

        foreach (['alice.all', 'bob.all', 'carol.all', 'dave.all'] as $username) {
            $this->assertDatabaseHas('users', ['username' => $username]);
        }
    } finally {
        @unlink(config('app.private_uploads').'/imports/'.$filename);
    }
});

test('import without offset and limit processes whole file', function () {
    // Backwards-compat: any caller that doesn't send offset/limit
    // should see the pre-slicing behavior - the whole CSV in one shot.
    $actor = User::factory()->canImport()->superuser()->create();

    $csv = "First Name,Username\n"
        ."alice,alice.full\n"
        ."bob,bob.full\n"
        ."carol,carol.full\n";

    $filename = 'slicefull-'.uniqid().'.csv';
    file_put_contents(config('app.private_uploads').'/imports/'.$filename, $csv);

    try {
        $import = \App\Models\Import::factory()->create([
            'created_by' => $actor->id,
            'file_path' => $filename,
            'import_type' => 'user',
            'header_row' => ['First Name', 'Username'],
            'first_row' => ['alice', 'alice.full'],
        ]);

        $this->actingAsForApi($actor);
        $this->postJson(
            route('api.imports.importFile', ['import' => $import->id]),
            ['import-type' => 'user', 'import' => $import->id],
        )->assertOk();

        foreach (['alice.full', 'bob.full', 'carol.full'] as $username) {
            $this->assertDatabaseHas('users', ['username' => $username]);
        }
    } finally {
        @unlink(config('app.private_uploads').'/imports/'.$filename);
    }
});
