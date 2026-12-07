<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\License;
use App\Models\Statuslabel;
use App\Models\User;

/**
 * Regression coverage for GHSA-944j-96m5-3vpp (accessories / consumables /
 * components) and GHSA-wgj5-4mrx-52rx (licenses). The four non-Asset
 * requestable endpoints had two paired gaps.
 *
 * 1. Authz: no `authorize()` call. Any authenticated user could hit them
 *    regardless of role. AssetController::requestable gated on
 *    `assets.view.requestable` but the other four did not. Fix: added
 *    `viewRequestable` policy methods on AccessoryPolicy, ConsumablePolicy,
 *    ComponentPolicy, LicensePolicy, each reusing the same
 *    `assets.view.requestable` permission so the five requestable
 *    endpoints share one consistent gate.
 *
 * 2. Search oracle: `TextSearch` on the request `search` param walked
 *    each model's full `$searchableAttributes`, which included
 *    admin-only columns (`notes` on accessories / consumables /
 *    components, `serial` + `notes` + `license_name` + `license_email` +
 *    `order_number` + `purchase_order` on licenses). The output-side
 *    transformer stripped those fields but the result-count
 *    differential still let a caller use the search param as a content
 *    oracle. Fix: scoped the search columns in each `requestable()`
 *    controller to the exact set the UI tab exposes (`name` +
 *    `model_number` on the three items, `name` on licenses).
 */
test('accessories requestable requires assets view requestable permission', function () {
    Accessory::factory()->create(['requestable' => 1]);

    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.accessories.requestable'))
        ->assertForbidden();
});

test('consumables requestable requires assets view requestable permission', function () {
    Consumable::factory()->create(['requestable' => 1]);

    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.consumables.requestable'))
        ->assertForbidden();
});

test('components requestable requires assets view requestable permission', function () {
    Component::factory()->create(['requestable' => 1]);

    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.components.requestable'))
        ->assertForbidden();
});

test('licenses requestable requires assets view requestable permission', function () {
    License::factory()->create(['requestable' => 1]);

    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.licenses.requestable'))
        ->assertForbidden();
});

test('models requestable requires assets view requestable permission', function () {
    AssetModel::factory()->create(['requestable' => 1]);

    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.assetmodels.requestable'))
        ->assertForbidden();
});

test('models requestable search cannot oracle notes', function () {
    $notesSentinel = 'INTERNAL-REORDER-FROM-ACME-ONLY';

    AssetModel::factory()->create([
        'requestable' => 1,
        'name' => 'MacBook Pro M3',
        'notes' => $notesSentinel,
    ]);

    $caller = User::factory()->viewRequestableAssets()->create();

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.assetmodels.requestable', ['search' => 'REORDER-FROM-ACME']))
        ->assertOk()
        ->json('total'))->toBe(0);

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.assetmodels.requestable', ['search' => 'MacBook']))
        ->assertOk()
        ->json('total'))->toBeGreaterThan(0);
});

test('accessories requestable search cannot oracle notes', function () {
    $notesSentinel = 'INTERNAL-REORDER-FROM-ACME-ONLY';

    Accessory::factory()->create([
        'requestable' => 1,
        'name' => 'Headphones',
        'notes' => $notesSentinel,
    ]);

    $caller = User::factory()->viewRequestableAssets()->create();

    $bySentinelSubstring = $this->actingAsForApi($caller)
        ->getJson(route('api.accessories.requestable', ['search' => 'REORDER-FROM-ACME']))
        ->assertOk()
        ->json();
    expect($bySentinelSubstring['total'])->toBe(0);

    $structuredOracle = $this->actingAsForApi($caller)
        ->getJson(route('api.accessories.requestable', [
            'search' => '{"notes":"is:'.$notesSentinel.'"}',
        ]))
        ->assertOk()
        ->json();
    expect($structuredOracle['total'])->toBe(0);

    $byName = $this->actingAsForApi($caller)
        ->getJson(route('api.accessories.requestable', ['search' => 'Headphones']))
        ->assertOk()
        ->json();
    expect($byName['total'])->toBeGreaterThan(0);
});

test('consumables requestable search cannot oracle notes', function () {
    $notesSentinel = 'INTERNAL-REORDER-FROM-ACME-ONLY';

    Consumable::factory()->create([
        'requestable' => 1,
        'name' => 'Printer Paper',
        'notes' => $notesSentinel,
    ]);

    $caller = User::factory()->viewRequestableAssets()->create();

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.consumables.requestable', ['search' => 'REORDER-FROM-ACME']))
        ->assertOk()
        ->json('total'))->toBe(0);

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.consumables.requestable', ['search' => 'Printer']))
        ->assertOk()
        ->json('total'))->toBeGreaterThan(0);
});

test('components requestable search cannot oracle notes', function () {
    $notesSentinel = 'INTERNAL-REORDER-FROM-ACME-ONLY';

    Component::factory()->create([
        'requestable' => 1,
        'name' => 'RAM Module',
        'notes' => $notesSentinel,
    ]);

    $caller = User::factory()->viewRequestableAssets()->create();

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.components.requestable', ['search' => 'REORDER-FROM-ACME']))
        ->assertOk()
        ->json('total'))->toBe(0);

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.components.requestable', ['search' => 'RAM']))
        ->assertOk()
        ->json('total'))->toBeGreaterThan(0);
});

test('licenses requestable search cannot oracle serial', function () {
    $notesSentinel = 'INTERNAL-REORDER-FROM-ACME-ONLY';
    $licenseSerialSentinel = 'ZX9Q7M2K-SECRET-PRODUCT-KEY';

    License::factory()->create([
        'requestable' => 1,
        'name' => 'Adobe CC',
        'serial' => $licenseSerialSentinel,
        'notes' => $notesSentinel,
        'license_name' => 'Alice Admin',
        'license_email' => 'alice@internal.example',
    ]);

    $caller = User::factory()->viewRequestableAssets()->create();

    $bySerialSubstring = $this->actingAsForApi($caller)
        ->getJson(route('api.licenses.requestable', ['search' => 'ZX9Q7M2K']))
        ->assertOk()
        ->json();
    expect($bySerialSubstring['total'])->toBe(0);

    $byNotesSubstring = $this->actingAsForApi($caller)
        ->getJson(route('api.licenses.requestable', ['search' => 'REORDER-FROM-ACME']))
        ->assertOk()
        ->json();
    expect($byNotesSubstring['total'])->toBe(0);

    $byLicenseName = $this->actingAsForApi($caller)
        ->getJson(route('api.licenses.requestable', ['search' => 'Alice']))
        ->assertOk()
        ->json();
    expect($byLicenseName['total'])->toBe(0);

    $byLicenseEmail = $this->actingAsForApi($caller)
        ->getJson(route('api.licenses.requestable', ['search' => 'alice@internal']))
        ->assertOk()
        ->json();
    expect($byLicenseEmail['total'])->toBe(0);

    $byName = $this->actingAsForApi($caller)
        ->getJson(route('api.licenses.requestable', ['search' => 'Adobe']))
        ->assertOk()
        ->json();
    expect($byName['total'])->toBeGreaterThan(0);
});

// GHSA-799x-8mjm-g656: the Asset requestable endpoint was the one
// sibling that missed the TextSearch-scoping fix from commit 9328fe7b8
// and continued to search notes, order_number, purchase_cost, and every
// unencrypted custom-field column (including show_in_requestable_list=0
// fields) through Asset::$searchableAttributes + searchCustomFields.
// Total count served as a boolean oracle for substring guessing.

test('assets requestable search cannot oracle notes', function () {
    $notesSentinel = 'INTERNAL-REORDER-FROM-ACME-ONLY';

    seedRequestableAsset(['notes' => $notesSentinel]);
    $caller = User::factory()->viewRequestableAssets()->create();

    $bySentinelSubstring = $this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', ['search' => 'REORDER-FROM-ACME']))
        ->assertOk()
        ->json();
    expect($bySentinelSubstring['total'])->toBe(0);

    $byName = $this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', ['search' => 'Oracle-Target']))
        ->assertOk()
        ->json();
    expect($byName['total'])->toBeGreaterThan(0);
});

test('assets requestable search cannot oracle order number', function () {
    seedRequestableAsset(['order_number' => 'PO-SECRET-7731']);
    $caller = User::factory()->viewRequestableAssets()->create();

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', ['search' => 'PO-SECRET-7731']))
        ->assertOk()
        ->json('total'))->toBe(0);
});

test('assets requestable search cannot oracle purchase cost', function () {
    seedRequestableAsset(['purchase_cost' => 4242.42]);
    $caller = User::factory()->viewRequestableAssets()->create();

    expect($this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', ['search' => '4242.42']))
        ->assertOk()
        ->json('total'))->toBe(0);
});

test('assets requestable search cannot oracle hidden custom field', function () {
    $field = CustomField::factory()->create([
        'name' => 'Hidden Serial Prefix',
        'show_in_requestable_list' => '0',
        'field_encrypted' => 0,
    ]);
    $fieldset = CustomFieldset::factory()->create(['name' => 'Oracle Fieldset']);
    $fieldset->fields()->attach($field, ['order' => 1, 'required' => false]);

    $asset = seedRequestableAsset([], $fieldset);
    $asset->{$field->db_column_name()} = 'CF-SECRET-CODE-9F3A1';
    $asset->save();

    $caller = User::factory()->viewRequestableAssets()->create();

    $bySubstring = $this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', ['search' => 'SECRET-CODE-9F3A']))
        ->assertOk()
        ->json('total');
    expect($bySubstring)->toBe(0);

    // Exact-match filter on the hidden field's db column must also be
    // ignored (the oracle also worked through per-field query params).
    $byExactMatch = $this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', [
            $field->db_column_name() => 'CF-SECRET-CODE-9F3A1',
        ]))
        ->assertOk()
        ->json('total');
    expect($byExactMatch)->toBeGreaterThan(0, 'Exact-match filter on a show_in_requestable_list=0 field must be ignored (query runs unfiltered), not act as an oracle.');
});

test('assets requestable exact match on visible custom field still works', function () {
    $field = CustomField::factory()->create([
        'name' => 'Visible SKU',
        'show_in_requestable_list' => '1',
        'field_encrypted' => 0,
    ]);
    $fieldset = CustomFieldset::factory()->create(['name' => 'Visible Fieldset']);
    $fieldset->fields()->attach($field, ['order' => 1, 'required' => false]);

    $asset = seedRequestableAsset([], $fieldset);
    $asset->{$field->db_column_name()} = 'VISIBLE-SKU-ABC';
    $asset->save();

    $caller = User::factory()->viewRequestableAssets()->create();

    $hit = $this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', [
            $field->db_column_name() => 'VISIBLE-SKU-ABC',
        ]))
        ->assertOk()
        ->json('total');
    expect($hit)->toBeGreaterThan(0);

    $miss = $this->actingAsForApi($caller)
        ->getJson(route('api.assets.requestable', [
            $field->db_column_name() => 'WRONG-VALUE',
        ]))
        ->assertOk()
        ->json('total');
    expect($miss)->toBe(0);
});

function seedRequestableAsset(array $overrides = [], ?CustomFieldset $fieldset = null): Asset
{
    $status = Statuslabel::where('name', 'Ready to Deploy')->first()
        ?? Statuslabel::factory()->rtd()->create(['name' => 'Ready to Deploy']);

    $modelAttrs = $fieldset ? ['fieldset_id' => $fieldset->id] : [];

    return Asset::factory()->create(array_merge([
        'name' => 'Oracle-Target',
        'requestable' => 1,
        'status_id' => $status->id,
        'model_id' => \App\Models\AssetModel::factory()->create($modelAttrs)->id,
    ], $overrides));
}
