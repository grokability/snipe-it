<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\Company;
use App\Models\Import;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Importing\AssetHistoryImportFileBuilder;

beforeEach(function () {
    Import::created(function (Import $import) {
        $this->beforeApplicationDestroyed(function () use ($import) {
            Storage::delete('private_uploads/imports/'.$import->file_path);
        });
    });
});

/**
 * Fail-closed pins on ItemImportRequest. The gate is driven by a
 * canonical allowlist (IMPORT_TYPES), not by a === compare against a
 * literal plus ucfirst()-concatenated dispatch. Any casing of the
 * superuser-only type must be rejected. Anything that is not an
 * exact known type must also be rejected before any class is
 * loaded.
 */

/**
 * @return array{actor: User, target: User, asset: Asset, import: Import}
 */
function makeAssetHistoryImportFixture(): array
{
    $actor = User::factory()->canImport()->create();
    $target = User::factory()->create(['username' => 'any.user']);
    $asset = Asset::factory()->create([
        'asset_tag' => 'AHIST-GATE-'.bin2hex(random_bytes(3)),
        'assigned_to' => null,
        'assigned_type' => null,
    ]);

    $file = AssetHistoryImportFileBuilder::new([
        'assetTag' => $asset->asset_tag,
        'name' => $target->username,
        'email' => '',
        'checkoutDate' => now()->subDay()->format('Y-m-d H:i:s'),
        'checkinDate' => now()->addDays(30)->format('Y-m-d H:i:s'),
    ]);

    $import = Import::factory()->assetHistory()->create([
        'created_by' => $actor->id,
        'file_path' => $file->saveToImportsDirectory(),
    ]);

    return compact('actor', 'target', 'asset', 'import');
}

function postAssetHistoryImportAs(User $actor, Import $import, string $importType): \Illuminate\Testing\TestResponse
{
    test()->actingAsForApi($actor);

    return test()->postJson(
        route('api.imports.importFile', ['import' => $import->id]),
        [
            'import-type' => $importType,
            'import' => $import->id,
            'match_username' => true,
        ],
    );
}

test('non-super with import perm is blocked for the exact lowercase casing', function () {
    ['actor' => $actor, 'asset' => $asset, 'import' => $import] = makeAssetHistoryImportFixture();

    $response = postAssetHistoryImportAs($actor, $import, 'assetHistory');

    expect($response->json('status'))->toBe('import-errors');
    $asset->refresh();
    expect($asset->assigned_to)->toBeNull();
});

test('uppercase-A casing is rejected (the originally reported bypass)', function () {
    ['actor' => $actor, 'asset' => $asset, 'import' => $import] = makeAssetHistoryImportFixture();

    $response = postAssetHistoryImportAs($actor, $import, 'AssetHistory');

    expect($response->json('status'))->toBe('import-errors');
    $asset->refresh();
    expect($asset->assigned_to)->toBeNull();
});

test('all-caps casing is rejected', function () {
    ['actor' => $actor, 'asset' => $asset, 'import' => $import] = makeAssetHistoryImportFixture();

    $response = postAssetHistoryImportAs($actor, $import, 'ASSETHISTORY');

    expect($response->json('status'))->toBe('import-errors');
    $asset->refresh();
    expect($asset->assigned_to)->toBeNull();
});

test('mixed casing is rejected', function () {
    ['actor' => $actor, 'asset' => $asset, 'import' => $import] = makeAssetHistoryImportFixture();

    $response = postAssetHistoryImportAs($actor, $import, 'AsSeThIsToRy');

    expect($response->json('status'))->toBe('import-errors');
    $asset->refresh();
    expect($asset->assigned_to)->toBeNull();
});

test('an unknown import-type string is rejected before any class is loaded', function () {
    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $actor->id]);

    $response = postAssetHistoryImportAs($actor, $import, 'FloorWax');

    expect($response->json('status'))->toBe('import-errors');
});

test('a would-be class-name-concat payload cannot reach new()', function () {
    // Pre-fix the raw input flowed into "App\Importer\{ucfirst}Importer"
    // and was handed to `new`. Any string that ucfirst-ed to a real
    // importer class would instantiate it. The allowlist must reject
    // anything that is not an exact canonical key regardless of what
    // class the old concatenation would have resolved.
    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $actor->id]);

    // 'item' would have become App\Importer\ItemImporter (the abstract
    // base used by the real importers) under the old shape.
    $response = postAssetHistoryImportAs($actor, $import, 'item');

    expect($response->json('status'))->toBe('import-errors');
});

test('uppercase-A casing from a non-super under FMCS cannot stamp a cross-tenant user', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->canImport()->forCompany($companyA->id)->create();
    $crossTenantUser = User::factory()->forCompany($companyB->id)->create(['username' => 'other.tenant']);
    $asset = Asset::factory()->create([
        'asset_tag' => 'AHIST-FMCS-CASING-1',
        'company_id' => $companyA->id,
        'assigned_to' => null,
        'assigned_type' => null,
    ]);

    $file = AssetHistoryImportFileBuilder::new([
        'assetTag' => $asset->asset_tag,
        'name' => $crossTenantUser->username,
        'email' => '',
        'checkoutDate' => now()->subDay()->format('Y-m-d H:i:s'),
        'checkinDate' => now()->addDays(30)->format('Y-m-d H:i:s'),
    ]);

    $import = Import::factory()->assetHistory()->create([
        'created_by' => $actor->id,
        'file_path' => $file->saveToImportsDirectory(),
    ]);

    $response = postAssetHistoryImportAs($actor, $import, 'AssetHistory');

    expect($response->json('status'))->toBe('import-errors');
    $asset->refresh();
    expect($asset->assigned_to)->toBeNull();
});

test('superuser can run asset history import regardless of casing', function () {
    ['asset' => $asset, 'import' => $import] = makeAssetHistoryImportFixture();
    $super = User::factory()->superuser()->create();

    $response = postAssetHistoryImportAs($super, $import, 'AssetHistory');

    expect($response->json('status'))->not->toBe('import-errors');
    $asset->refresh();
    expect($asset->assigned_to)->not->toBeNull();
});

test('non-super with import perm can still run the ordinary asset importer', function () {
    $actor = User::factory()->canImport()->create();
    $import = Import::factory()->create(['created_by' => $actor->id]);

    $response = postAssetHistoryImportAs($actor, $import, 'asset');

    expect($response->json('messages'))->not->toContain(trans('general.unauthorized'));
});
