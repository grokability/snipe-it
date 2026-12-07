<?php

use App\Models\Accessory;
use App\Models\AssetModel;
use App\Models\Consumable;
use App\Models\License;
use App\Models\PredefinedKit;
use App\Models\User;

/**
 * Regression tests for the update-path / storeModel sibling of the store-side
 * authorization bypass covered by AttachKitItemsTest. The original fix for
 * CVE-2026-55478 added findOrFail + authorize('view', $object) to the three
 * store methods but left the parallel update methods (updateLicense,
 * updateConsumable, updateAccessory, updateModel) and storeModel without the
 * object-level view check. This test file locks in the follow-up fix that
 * mirrors the store-method pattern in those five methods.
 *
 * Each resource has three tests:
 *   - kit-edit permission required (without it, 403)
 *   - view permission on the object required (without it, 403)
 *   - both permissions together succeed (200)
 */
// -------------------------------------------------------------------------
// Licenses (update)
// -------------------------------------------------------------------------

test('updating kit license requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $license = License::factory()->create();
    $kit->licenses()->attach($license->id, ['quantity' => 1]);

    $this->actingAsForApi(User::factory()->viewLicenses()->create())
        ->putJson(route('api.kits.licenses.update', ['kit_id' => $kit->id, 'license_id' => $license->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseHas('kits_licenses', ['kit_id' => $kit->id, 'license_id' => $license->id, 'quantity' => 1]);
});

test('updating kit license requires view permission on license', function () {
    $kit = PredefinedKit::factory()->create();
    $license = License::factory()->create();

    // The bypass: kits.edit alone previously let a user attach (and leak)
    // a license they could not read directly.
    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->putJson(route('api.kits.licenses.update', ['kit_id' => $kit->id, 'license_id' => $license->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_licenses', ['kit_id' => $kit->id, 'license_id' => $license->id]);
});

test('can update kit license with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $license = License::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewLicenses()->create())
        ->putJson(route('api.kits.licenses.update', ['kit_id' => $kit->id, 'license_id' => $license->id]), ['quantity' => 5])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_licenses', ['kit_id' => $kit->id, 'license_id' => $license->id, 'quantity' => 5]);
});

// -------------------------------------------------------------------------
// Consumables (update)
// -------------------------------------------------------------------------

test('updating kit consumable requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $consumable = Consumable::factory()->create();
    $kit->consumables()->attach($consumable->id, ['quantity' => 1]);

    $this->actingAsForApi(User::factory()->viewConsumables()->create())
        ->putJson(route('api.kits.consumables.update', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseHas('kits_consumables', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id, 'quantity' => 1]);
});

test('updating kit consumable requires view permission on consumable', function () {
    $kit = PredefinedKit::factory()->create();
    $consumable = Consumable::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->putJson(route('api.kits.consumables.update', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_consumables', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]);
});

test('can update kit consumable with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $consumable = Consumable::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewConsumables()->create())
        ->putJson(route('api.kits.consumables.update', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]), ['quantity' => 5])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_consumables', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id, 'quantity' => 5]);
});

// -------------------------------------------------------------------------
// Accessories (update)
// -------------------------------------------------------------------------

test('updating kit accessory requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $accessory = Accessory::factory()->create();
    $kit->accessories()->attach($accessory->id, ['quantity' => 1]);

    $this->actingAsForApi(User::factory()->viewAccessories()->create())
        ->putJson(route('api.kits.accessories.update', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseHas('kits_accessories', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id, 'quantity' => 1]);
});

test('updating kit accessory requires view permission on accessory', function () {
    $kit = PredefinedKit::factory()->create();
    $accessory = Accessory::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->putJson(route('api.kits.accessories.update', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_accessories', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]);
});

test('can update kit accessory with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $accessory = Accessory::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewAccessories()->create())
        ->putJson(route('api.kits.accessories.update', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]), ['quantity' => 5])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_accessories', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id, 'quantity' => 5]);
});

// -------------------------------------------------------------------------
// Models (attach + update)
// -------------------------------------------------------------------------

test('attaching kit model requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $model = AssetModel::factory()->create();

    $this->actingAsForApi(User::factory()->viewAssetModels()->create())
        ->postJson(route('api.kits.models.store', $kit), ['model' => $model->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_models', ['kit_id' => $kit->id, 'model_id' => $model->id]);
});

test('attaching kit model requires view permission on model', function () {
    $kit = PredefinedKit::factory()->create();
    $model = AssetModel::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->postJson(route('api.kits.models.store', $kit), ['model' => $model->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_models', ['kit_id' => $kit->id, 'model_id' => $model->id]);
});

test('can attach kit model with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $model = AssetModel::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewAssetModels()->create())
        ->postJson(route('api.kits.models.store', $kit), ['model' => $model->id, 'quantity' => 1])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_models', ['kit_id' => $kit->id, 'model_id' => $model->id]);
});

test('updating kit model requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $model = AssetModel::factory()->create();
    $kit->models()->attach($model->id, ['quantity' => 1]);

    $this->actingAsForApi(User::factory()->viewAssetModels()->create())
        ->putJson(route('api.kits.models.update', ['kit_id' => $kit->id, 'model_id' => $model->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseHas('kits_models', ['kit_id' => $kit->id, 'model_id' => $model->id, 'quantity' => 1]);
});

test('updating kit model requires view permission on model', function () {
    $kit = PredefinedKit::factory()->create();
    $model = AssetModel::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->putJson(route('api.kits.models.update', ['kit_id' => $kit->id, 'model_id' => $model->id]), ['quantity' => 5])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_models', ['kit_id' => $kit->id, 'model_id' => $model->id]);
});

test('can update kit model with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $model = AssetModel::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewAssetModels()->create())
        ->putJson(route('api.kits.models.update', ['kit_id' => $kit->id, 'model_id' => $model->id]), ['quantity' => 5])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_models', ['kit_id' => $kit->id, 'model_id' => $model->id, 'quantity' => 5]);
});
