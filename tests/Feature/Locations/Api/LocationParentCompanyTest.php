<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\User;

/**
 * Verifies that a location cannot be given a parent that belongs to a different
 * company when FMCS is enabled, and that the check is bypassed when FMCS is off.
 *
 * The API update case also covers the scenario where only parent_id changes
 * (company_id not included in the request), to ensure the check runs regardless.
 */
// -----------------------------------------------------------------------
// store (create)
// -----------------------------------------------------------------------

test('cannot create location with cross company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->postJson(route('api.locations.store'), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('error');

    expect(Location::where('name', 'Location B')->exists())->toBeFalse();
});

test('can create location with same company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->postJson(route('api.locations.store'), [
            'name' => 'Location B',
            'company_id' => $acme->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('success');

    expect(Location::where('name', 'Location B')->exists())->toBeTrue();
});

test('can create location with cross company parent when fmcs disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->postJson(route('api.locations.store'), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('success');

    expect(Location::where('name', 'Location B')->exists())->toBeTrue();
});

// -----------------------------------------------------------------------
// update
// -----------------------------------------------------------------------

test('cannot update location to cross company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $globex->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->patchJson(route('api.locations.update', $location), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('error');

    expect($location->fresh()->parent_id)->toBeNull();
});

test('cannot update location parent id only to cross company parent when fmcs enabled', function () {
    // Ensures the check fires even when company_id is not included in the request.
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $globex->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->patchJson(route('api.locations.update', $location), [
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('error');

    expect($location->fresh()->parent_id)->toBeNull();
});

test('can update location to same company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $acme->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->patchJson(route('api.locations.update', $location), [
            'name' => 'Location B',
            'company_id' => $acme->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('success');

    expect($location->fresh()->parent_id)->toEqual($parentLocation->id);
});

test('can update location to cross company parent when fmcs disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $globex->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->patchJson(route('api.locations.update', $location), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('success');

    expect($location->fresh()->parent_id)->toEqual($parentLocation->id);
});

test('scoped actor cannot create location with cross company parent under fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $foreignParent = Location::factory()->create(['company_id' => $globex->id]);
    $scopedActor = User::factory()->createLocations()->forCompany($acme)->create();

    $this->actingAsForApi($scopedActor)
        ->postJson(route('api.locations.store'), [
            'name' => 'Forged Child',
            'company_id' => $acme->id,
            'parent_id' => $foreignParent->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('error');

    expect(Location::where('name', 'Forged Child')->exists())->toBeFalse();
});

test('scoped actor cannot update location to cross company parent under fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $foreignParent = Location::factory()->create(['company_id' => $globex->id]);
    $ownLocation = Location::factory()->create(['company_id' => $acme->id]);
    $scopedActor = User::factory()->editLocations()->forCompany($acme)->create();

    $this->actingAsForApi($scopedActor)
        ->patchJson(route('api.locations.update', $ownLocation), [
            'parent_id' => $foreignParent->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('error');

    expect($ownLocation->fresh()->parent_id)->toBeNull();
});

test('scoped actor cannot create location with cross company parent under scoped locations fmcs', function () {
    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $foreignParent = Location::factory()->create(['company_id' => $globex->id]);
    $scopedActor = User::factory()->createLocations()->forCompany($acme)->create();

    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $this->actingAsForApi($scopedActor)
        ->postJson(route('api.locations.store'), [
            'name' => 'Forged Child Scoped',
            'company_id' => $acme->id,
            'parent_id' => $foreignParent->id,
        ])
        ->assertOk()
        ->assertStatusMessageIs('error');

    expect(Location::where('name', 'Forged Child Scoped')->exists())->toBeFalse();
});

// -----------------------------------------------------------------------
// Model-rule defense in depth
//
// The controller checks above are the primary reject path for
// API/UI/bulk callers. The same invariant is also enforced by the
// parent_matches_location_company validation rule on the Location
// model, which catches any save() that skips the controller entirely
// (importer, seeder, job, future controller). These tests write
// directly to the model to prove the rule fires without any HTTP
// request in the mix.
// -----------------------------------------------------------------------

test('model save rejects cross company parent under fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create();
    $globex = Company::factory()->create();
    $foreignParent = Location::factory()->create(['company_id' => $globex->id]);

    $location = Location::factory()->make([
        'name' => 'Direct-Save Attempt',
        'company_id' => $acme->id,
        'parent_id' => $foreignParent->id,
    ]);

    expect($location->save())->toBeFalse();
    expect(Location::where('name', 'Direct-Save Attempt')->exists())->toBeFalse();
});

test('model save allows same company parent under fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create();
    $sameCompanyParent = Location::factory()->create(['company_id' => $acme->id]);

    $location = Location::factory()->make([
        'name' => 'Direct-Save Same Company',
        'company_id' => $acme->id,
        'parent_id' => $sameCompanyParent->id,
    ]);

    expect($location->save())->toBeTrue();
});

test('model save allows cross company parent when fmcs disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $acme = Company::factory()->create();
    $globex = Company::factory()->create();
    $foreignParent = Location::factory()->create(['company_id' => $globex->id]);

    $location = Location::factory()->make([
        'name' => 'Direct-Save FMCS Off',
        'company_id' => $acme->id,
        'parent_id' => $foreignParent->id,
    ]);

    expect($location->save())->toBeTrue();
});

// GHSA-vx68-xhq6-9gmr: cross-company parent rejection used to interpolate
// the parent location's name and company name into the error message,
// leaking cross-tenant names to any caller with locations.create /
// locations.edit permission. The rejection now returns a generic message
// when the caller cannot see the parent location. Superusers and callers
// whose pivot includes the parent's company still get the detailed
// diagnostic.

test('api store cross company parent does not leak name to non superuser', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $actor = $companyA->users()->save(User::factory()->createLocations()->make());

    $secret = Location::factory()->make(['name' => 'Vault Secret HQ']);
    $secret->company_id = $companyB->id;
    $secret->setValidating(false);
    $secret->save();

    $response = $this->actingAsForApi($actor)->postJson(
        route('api.locations.store'),
        [
            'name' => 'probe',
            'company_id' => $companyA->id,
            'parent_id' => $secret->id,
        ]
    );

    $response->assertOk()->assertStatusMessageIs('error');
    $this->assertStringNotContainsString('Vault Secret HQ', (string) $response->json('messages'));
});

test('api store cross company parent still discloses to superuser', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $secret = Location::factory()->create([
        'name' => 'Vault Secret HQ',
        'company_id' => $companyB->id,
    ]);

    $response = $this->actingAsForApi(User::factory()->superuser()->create())->postJson(
        route('api.locations.store'),
        [
            'name' => 'probe',
            'company_id' => $companyA->id,
            'parent_id' => $secret->id,
        ]
    );

    $response->assertOk()->assertStatusMessageIs('error');
    $this->assertStringContainsString('Vault Secret HQ', (string) $response->json('messages'));
});

test('api update cross company parent does not leak name to non superuser', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $actor = $companyA->users()->save(User::factory()->editLocations()->make());

    $own = Location::factory()->create(['name' => 'My Loc', 'company_id' => $companyA->id]);

    $secret = Location::factory()->make(['name' => 'Vault Secret HQ']);
    $secret->company_id = $companyB->id;
    $secret->setValidating(false);
    $secret->save();

    $response = $this->actingAsForApi($actor)->patchJson(
        route('api.locations.update', $own->id),
        ['parent_id' => $secret->id]
    );

    $response->assertOk()->assertStatusMessageIs('error');
    $this->assertStringNotContainsString('Vault Secret HQ', (string) $response->json('messages'));
});
