<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Department;
use App\Models\License;
use App\Models\Location;
use App\Models\User;

/**
 * Regression coverage for the explicit JSON `company_id: null`
 * bypass. With FMCS on and floater mode on, a non-superuser was
 * able to detach records from their tenant scope by sending
 * `{"company_id": null}` to single-item update endpoints. The
 * controller called `fill($request->all())` (which wrote null) and
 * then a `filled('company_id')` guard treated explicit null as
 * absent and skipped the re-coercion branch.
 */
beforeEach(function () {
    $this->companyA = Company::factory()->create();
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->enableFloaterMode();
});

test('non-superuser cannot null a locations company via explicit null', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->enableFloaterMode();

    $location = Location::factory()->create(['company_id' => $this->companyA->id]);
    $actor = User::factory()->forCompany($this->companyA->id)->editLocations()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.locations.update', $location->id), [
            'name' => $location->name,
            'company_id' => null,
        ])
        ->assertOk();

    expect($location->fresh()->company_id)->toBe($this->companyA->id);
});

test('non-superuser cannot null an accessory company via explicit null', function () {
    $accessory = Accessory::factory()->create(['company_id' => $this->companyA->id]);
    $actor = User::factory()->forCompany($this->companyA->id)->editAccessories()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.accessories.update', $accessory->id), [
            'name' => $accessory->name,
            'company_id' => null,
        ])
        ->assertOk();

    expect($accessory->fresh()->company_id)->toBe($this->companyA->id);
});

test('non-superuser cannot null a components company via explicit null', function () {
    $component = Component::factory()->create(['company_id' => $this->companyA->id]);
    $actor = User::factory()->forCompany($this->companyA->id)->editComponents()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.components.update', $component->id), [
            'name' => $component->name,
            'qty' => $component->qty,
            'category_id' => $component->category_id,
            'company_id' => null,
        ])
        ->assertOk();

    expect($component->fresh()->company_id)->toBe($this->companyA->id);
});

test('non-superuser cannot null a consumables company via explicit null', function () {
    $consumable = Consumable::factory()->create(['company_id' => $this->companyA->id]);
    // ConsumablesController::update uses StoreConsumableRequest which
    // authorizes on `create`. Grant both.
    $actor = User::factory()->forCompany($this->companyA->id)->createConsumables()->editConsumables()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.consumables.update', $consumable->id), [
            'name' => $consumable->name,
            'qty' => $consumable->qty,
            'category_id' => $consumable->category_id,
            'company_id' => null,
        ])
        ->assertOk();

    expect($consumable->fresh()->company_id)->toBe($this->companyA->id);
});

test('non-superuser cannot null a licenses company via explicit null', function () {
    $license = License::factory()->create(['company_id' => $this->companyA->id]);
    $actor = User::factory()->forCompany($this->companyA->id)->editLicenses()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.licenses.update', $license->id), [
            'name' => $license->name,
            'seats' => $license->seats,
            'category_id' => $license->category_id,
            'company_id' => null,
        ])
        ->assertOk();

    expect($license->fresh()->company_id)->toBe($this->companyA->id);
});

test('non-superuser cannot null a departments company via explicit null', function () {
    $department = Department::factory()->create(['company_id' => $this->companyA->id]);
    $actor = User::factory()->forCompany($this->companyA->id)->editDepartments()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.departments.update', $department->id), [
            'name' => $department->name,
            'company_id' => null,
        ])
        ->assertOk();

    expect($department->fresh()->company_id)->toBe($this->companyA->id);
});

test('non-superuser cannot null an assets company via explicit null', function () {
    $asset = Asset::factory()->for($this->companyA)->create();
    $actor = User::factory()->forCompany($this->companyA->id)->editAssets()->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.assets.update', $asset->id), [
            'asset_tag' => $asset->asset_tag,
            'company_id' => null,
        ])
        ->assertOk();

    expect($asset->fresh()->company_id)->toBe($this->companyA->id);
});
