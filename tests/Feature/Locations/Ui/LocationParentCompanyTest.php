<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\User;

/**
 * Verifies that a location cannot be given a parent that belongs to a different
 * company when FMCS is enabled, and that the check is bypassed when FMCS is off.
 */
// -----------------------------------------------------------------------
// store (create)
// -----------------------------------------------------------------------

test('cannot create location with cross company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->from(route('locations.create'))
        ->post(route('locations.store'), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertRedirect(route('locations.create'))
        ->assertSessionHas('error');

    expect(Location::where('name', 'Location B')->exists())->toBeFalse();
});

test('can create location with same company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.store'), [
            'name' => 'Location B',
            'company_id' => $acme->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHasNoErrors();

    expect(Location::where('name', 'Location B')->exists())->toBeTrue();
});

test('can create location with cross company parent when fmcs disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.store'), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHasNoErrors();

    expect(Location::where('name', 'Location B')->exists())->toBeTrue();
});

// -----------------------------------------------------------------------
// update (edit)
// -----------------------------------------------------------------------

test('cannot update location to cross company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $globex->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->from(route('locations.edit', $location))
        ->put(route('locations.update', $location), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertRedirect(route('locations.edit', $location))
        ->assertSessionHas('error');

    expect($location->fresh()->parent_id)->toBeNull();
});

test('can update location to same company parent when fmcs enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $acme->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('locations.update', $location), [
            'name' => 'Location B',
            'company_id' => $acme->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHasNoErrors();

    expect($location->fresh()->parent_id)->toEqual($parentLocation->id);
});

test('can update location to cross company parent when fmcs disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $acme = Company::factory()->create(['name' => 'Acme']);
    $globex = Company::factory()->create(['name' => 'Globex']);

    $parentLocation = Location::factory()->create(['company_id' => $acme->id]);
    $location = Location::factory()->create(['name' => 'Location B', 'company_id' => $globex->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('locations.update', $location), [
            'name' => 'Location B',
            'company_id' => $globex->id,
            'parent_id' => $parentLocation->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHasNoErrors();

    expect($location->fresh()->parent_id)->toEqual($parentLocation->id);
});

// GHSA-vx68-xhq6-9gmr: cross-company parent rejection used to leak the
// parent location's name via a flash error message on the web path.

test('ui store cross company parent does not leak name to non superuser', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $actor = $companyA->users()->save(User::factory()->createLocations()->make());

    $secret = Location::factory()->make(['name' => 'Vault Secret HQ']);
    $secret->company_id = $companyB->id;
    $secret->setValidating(false);
    $secret->save();

    $response = $this->actingAs($actor)->post(
        route('locations.store'),
        [
            'name' => 'probe',
            'company_id' => $companyA->id,
            'parent_id' => $secret->id,
        ]
    );

    $errorMessage = (string) session('error');
    $this->assertStringNotContainsString('Vault Secret HQ', $errorMessage);
});

test('ui store cross company parent still discloses to superuser', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $secret = Location::factory()->create([
        'name' => 'Vault Secret HQ',
        'company_id' => $companyB->id,
    ]);

    $response = $this->actingAs(User::factory()->superuser()->create())->post(
        route('locations.store'),
        [
            'name' => 'probe',
            'company_id' => $companyA->id,
            'parent_id' => $secret->id,
        ]
    );

    $errorMessage = (string) session('error');
    $this->assertStringContainsString('Vault Secret HQ', $errorMessage);
});
