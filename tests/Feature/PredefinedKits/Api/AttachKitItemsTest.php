<?php

use App\Models\Accessory;
use App\Models\Consumable;
use App\Models\License;
use App\Models\PredefinedKit;
use App\Models\User;

// -------------------------------------------------------------------------
// Licenses
// -------------------------------------------------------------------------

test('attaching license requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $license = License::factory()->create();

    $this->actingAsForApi(User::factory()->viewLicenses()->create())
        ->postJson(route('api.kits.licenses.store', $kit), ['license' => $license->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_licenses', ['kit_id' => $kit->id, 'license_id' => $license->id]);
});

test('attaching license requires view permission on license', function () {
    $kit = PredefinedKit::factory()->create();
    $license = License::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->postJson(route('api.kits.licenses.store', $kit), ['license' => $license->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_licenses', ['kit_id' => $kit->id, 'license_id' => $license->id]);
});

test('can attach license with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $license = License::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewLicenses()->create())
        ->postJson(route('api.kits.licenses.store', $kit), ['license' => $license->id, 'quantity' => 1])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_licenses', ['kit_id' => $kit->id, 'license_id' => $license->id]);
});

// -------------------------------------------------------------------------
// Consumables
// -------------------------------------------------------------------------

test('attaching consumable requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $consumable = Consumable::factory()->create();

    $this->actingAsForApi(User::factory()->viewConsumables()->create())
        ->postJson(route('api.kits.consumables.store', $kit), ['consumable' => $consumable->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_consumables', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]);
});

test('attaching consumable requires view permission on consumable', function () {
    $kit = PredefinedKit::factory()->create();
    $consumable = Consumable::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->postJson(route('api.kits.consumables.store', $kit), ['consumable' => $consumable->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_consumables', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]);
});

test('can attach consumable with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $consumable = Consumable::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewConsumables()->create())
        ->postJson(route('api.kits.consumables.store', $kit), ['consumable' => $consumable->id, 'quantity' => 1])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_consumables', ['kit_id' => $kit->id, 'consumable_id' => $consumable->id]);
});

// -------------------------------------------------------------------------
// Accessories
// -------------------------------------------------------------------------

test('attaching accessory requires kit edit permission', function () {
    $kit = PredefinedKit::factory()->create();
    $accessory = Accessory::factory()->create();

    $this->actingAsForApi(User::factory()->viewAccessories()->create())
        ->postJson(route('api.kits.accessories.store', $kit), ['accessory' => $accessory->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_accessories', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]);
});

test('attaching accessory requires view permission on accessory', function () {
    $kit = PredefinedKit::factory()->create();
    $accessory = Accessory::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->create())
        ->postJson(route('api.kits.accessories.store', $kit), ['accessory' => $accessory->id, 'quantity' => 1])
        ->assertForbidden();

    $this->assertDatabaseMissing('kits_accessories', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]);
});

test('can attach accessory with both permissions', function () {
    $kit = PredefinedKit::factory()->create();
    $accessory = Accessory::factory()->create();

    $this->actingAsForApi(User::factory()->editPredefinedKits()->viewAccessories()->create())
        ->postJson(route('api.kits.accessories.store', $kit), ['accessory' => $accessory->id, 'quantity' => 1])
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertDatabaseHas('kits_accessories', ['kit_id' => $kit->id, 'accessory_id' => $accessory->id]);
});
