<?php

use App\Livewire\FieldsetFieldPicker;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\User;
use Livewire\Livewire;

/**
 * User with view + create + edit on customfields. The policies
 * require all three to reach every phase of the picker.
 */
function editorUser(): User
{
    return User::factory()
        ->viewCustomFields()
        ->createCustomFields()
        ->editCustomFields()
        ->create();
}

// --- Security ---------------------------------------------------------

test('edit phase rejects user without customfields edit permission', function () {
    $fieldset = CustomFieldset::factory()->create();
    $field = CustomField::factory()->create();
    $fieldset->fields()->attach($field, ['order' => 1, 'required' => false]);

    $noEdit = User::factory()->viewCustomFields()->createCustomFields()->create();

    try {
        Livewire::actingAs($noEdit)
            ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
            ->call('detach', $field->id);
    } catch (\Illuminate\Auth\Access\AuthorizationException $e) {
        // expected
    }

    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $field->id,
    ]);
});

test('create phase mount rejects user without customfields create permission', function () {
    Livewire::actingAs(User::factory()->viewCustomFields()->create())
        ->test(FieldsetFieldPicker::class)
        ->assertStatus(403);
});

test('mount allows editor user', function () {
    $fieldset = CustomFieldset::factory()->create();

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->assertStatus(200);
});

test('mutating actions leave pivot untouched for unauthorized user', function () {
    $fieldset = CustomFieldset::factory()->create();
    $attachedField = CustomField::factory()->create();
    $wouldBeAttached = CustomField::factory()->create();
    $fieldset->fields()->attach($attachedField, ['order' => 1, 'required' => false]);

    $viewer = User::factory()->viewCustomFields()->create();

    // boot() throws AuthorizationException. Catch Throwable so the
    // test stays tied to the invariant that matters - the pivot
    // row wasn't written - not to which layer rejected it.
    try {
        Livewire::actingAs($viewer)
            ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
            ->call('attach', $wouldBeAttached->id);
    } catch (\Throwable $e) {
        // expected
    }

    $this->assertDatabaseMissing('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $wouldBeAttached->id,
    ]);
});

// --- Create phase -----------------------------------------------------

test('create fieldset persists row and flips to edit phase', function () {
    $user = editorUser();

    Livewire::actingAs($user)
        ->test(FieldsetFieldPicker::class)
        ->assertSet('fieldsetId', 0)
        ->set('name', 'My New Fieldset')
        ->call('createFieldset')
        ->assertSet('fieldsetId', fn ($v) => $v > 0);

    $this->assertDatabaseHas('custom_fieldsets', [
        'name' => 'My New Fieldset',
        'created_by' => $user->id,
    ]);
});

test('create fieldset rejects duplicate name', function () {
    CustomFieldset::factory()->create(['name' => 'Already There']);
    $countBefore = CustomFieldset::count();

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class)
        ->set('name', 'Already There')
        ->call('createFieldset')
        ->assertHasErrors(['name' => 'unique']);

    $this->assertDatabaseCount('custom_fieldsets', $countBefore);
});

test('create fieldset rejects empty name', function () {
    $countBefore = CustomFieldset::count();

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class)
        ->set('name', '')
        ->call('createFieldset')
        ->assertHasErrors(['name' => 'required']);

    $this->assertDatabaseCount('custom_fieldsets', $countBefore);
});

test('create fieldset syncs auto add fields with sequential order', function () {
    $auto1 = CustomField::factory()->create(['name' => 'Alpha', 'auto_add_to_fieldsets' => '1']);
    $auto2 = CustomField::factory()->create(['name' => 'Bravo', 'auto_add_to_fieldsets' => '1']);
    CustomField::factory()->create(['name' => 'NotAuto', 'auto_add_to_fieldsets' => '0']);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class)
        ->set('name', 'Auto-Populated')
        ->call('createFieldset');

    $fieldset = CustomFieldset::where('name', 'Auto-Populated')->sole();

    // Alphabetical name sort, Alpha=1 then Bravo=2. Required
    // defaults false.
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $auto1->id,
        'order' => 1,
        'required' => 0,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $auto2->id,
        'order' => 2,
        'required' => 0,
    ]);
});

// --- Edit phase: rename -----------------------------------------------

test('updated name persists rename', function () {
    $fieldset = CustomFieldset::factory()->create(['name' => 'Original']);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->set('name', 'Renamed');

    $this->assertDatabaseHas('custom_fieldsets', [
        'id' => $fieldset->id,
        'name' => 'Renamed',
    ]);
});

test('rename to same name passes via ignore self', function () {
    $fieldset = CustomFieldset::factory()->create(['name' => 'Keep This Name']);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->set('name', 'Keep This Name')
        ->assertHasNoErrors();
});

test('rename to another fieldsets name fails', function () {
    CustomFieldset::factory()->create(['name' => 'Taken Already']);
    $two = CustomFieldset::factory()->create(['name' => 'Free Name']);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $two])
        ->set('name', 'Taken Already')
        ->assertHasErrors(['name' => 'unique']);

    $this->assertDatabaseHas('custom_fieldsets', ['id' => $two->id, 'name' => 'Free Name']);
});

// --- Edit phase: single-row actions -----------------------------------

test('attach adds pivot row with next order', function () {
    $fieldset = CustomFieldset::factory()->create();
    $existing = CustomField::factory()->create();
    $new = CustomField::factory()->create();
    $fieldset->fields()->attach($existing, ['order' => 1, 'required' => false]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->call('attach', $new->id);

    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $new->id,
        'order' => 2,
        'required' => 0,
    ]);
});

test('attach skips already attached field', function () {
    $fieldset = CustomFieldset::factory()->create();
    $field = CustomField::factory()->create();
    $fieldset->fields()->attach($field, ['order' => 5, 'required' => true]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->call('attach', $field->id);

    // Still exactly one row for this fieldset. Existing order +
    // required unchanged (not stomped by the duplicate attach).
    // Scoped to our fieldset because a migration seeds an unrelated
    // MAC-Address pivot row at DB setup time.
    expect(\DB::table('custom_field_custom_fieldset')
        ->where('custom_fieldset_id', $fieldset->id)
        ->count())->toBe(1);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $field->id,
        'order' => 5,
        'required' => 1,
    ]);
});

test('detach removes pivot and clears from selection', function () {
    $fieldset = CustomFieldset::factory()->create();
    $field = CustomField::factory()->create();
    $fieldset->fields()->attach($field, ['order' => 1, 'required' => false]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->set('selectedFieldIds', [$field->id])
        ->call('detach', $field->id)
        ->assertSet('selectedFieldIds', []);

    $this->assertDatabaseMissing('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $field->id,
    ]);
});

test('toggle required flips pivot bool and preserves order', function () {
    $fieldset = CustomFieldset::factory()->create();
    $field = CustomField::factory()->create();
    $fieldset->fields()->attach($field, ['order' => 7, 'required' => false]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->call('toggleRequired', $field->id);

    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $field->id,
        'order' => 7,
        'required' => 1,
    ]);
});

// --- Edit phase: reorder ----------------------------------------------

test('reorder moves item to target position and preserves required flags', function () {
    $fieldset = CustomFieldset::factory()->create();
    [$a, $b, $c, $d] = CustomField::factory()->count(4)->create();
    $fieldset->fields()->attach($a, ['order' => 1, 'required' => true]);
    $fieldset->fields()->attach($b, ['order' => 2, 'required' => false]);
    $fieldset->fields()->attach($c, ['order' => 3, 'required' => true]);
    $fieldset->fields()->attach($d, ['order' => 4, 'required' => false]);

    // Move d (currently last) to position 0 (first).
    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->call('reorder', $d->id, 0);

    // Final order: d, a, b, c. Required flag preserved per row.
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $d->id,
        'order' => 1,
        'required' => 0,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $a->id,
        'order' => 2,
        'required' => 1,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $b->id,
        'order' => 3,
        'required' => 0,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $c->id,
        'order' => 4,
        'required' => 1,
    ]);
});

// --- Edit phase: bulk actions -----------------------------------------

test('bulk attach adds multiple and dedupes against already attached', function () {
    $fieldset = CustomFieldset::factory()->create();
    [$existing, $new1, $new2] = CustomField::factory()->count(3)->create();
    $fieldset->fields()->attach($existing, ['order' => 1, 'required' => false]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->set('selectedAvailableIds', [$existing->id, $new1->id, $new2->id])
        ->call('bulkAttach')
        ->assertSet('selectedAvailableIds', []);

    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $new1->id,
        'order' => 2,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $new2->id,
        'order' => 3,
    ]);
    expect(\DB::table('custom_field_custom_fieldset')
        ->where('custom_fieldset_id', $fieldset->id)
        ->count())->toBe(3);
});

test('bulk remove detaches everything selected and clears selection', function () {
    $fieldset = CustomFieldset::factory()->create();
    [$a, $b, $c] = CustomField::factory()->count(3)->create();
    $fieldset->fields()->attach($a, ['order' => 1, 'required' => false]);
    $fieldset->fields()->attach($b, ['order' => 2, 'required' => false]);
    $fieldset->fields()->attach($c, ['order' => 3, 'required' => false]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->set('selectedFieldIds', [$a->id, $c->id])
        ->call('bulkRemove')
        ->assertSet('selectedFieldIds', []);

    $this->assertDatabaseMissing('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $a->id,
    ]);
    $this->assertDatabaseMissing('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $c->id,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $b->id,
    ]);
});

test('bulk set required updates every selected row', function () {
    $fieldset = CustomFieldset::factory()->create();
    [$a, $b] = CustomField::factory()->count(2)->create();
    $fieldset->fields()->attach($a, ['order' => 1, 'required' => false]);
    $fieldset->fields()->attach($b, ['order' => 2, 'required' => false]);

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->set('selectedFieldIds', [$a->id, $b->id])
        ->call('bulkSetRequired', true);

    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $a->id,
        'required' => 1,
        'order' => 1,
    ]);
    $this->assertDatabaseHas('custom_field_custom_fieldset', [
        'custom_fieldset_id' => $fieldset->id,
        'custom_field_id' => $b->id,
        'required' => 1,
        'order' => 2,
    ]);
});

test('toggle select all available merges additively across pages', function () {
    $fieldset = CustomFieldset::factory()->create();

    Livewire::actingAs(editorUser())
        ->test(FieldsetFieldPicker::class, ['fieldset' => $fieldset])
        ->call('toggleSelectAllAvailable', true, [10, 11, 12])
        ->assertSet('selectedAvailableIds', [10, 11, 12])
        ->call('toggleSelectAllAvailable', true, [20, 21])
        ->assertSet('selectedAvailableIds', [10, 11, 12, 20, 21])
        ->call('toggleSelectAllAvailable', false, [10, 11, 12])
        ->assertSet('selectedAvailableIds', [20, 21]);
});
