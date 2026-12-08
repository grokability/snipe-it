<?php

use App\Models\Asset;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;

/**
 * Cross-tenant tests for the advanced-search filter payload on Users and
 * Hardware under all three FMCS modes (strict, floater, location-scoped).
 *
 * Users is called out separately because User-to-Company resolves
 * through the company_user pivot rather than the companyable_id column
 * every other model uses.
 */
beforeEach(function () {
    [$this->companyA, $this->companyB] = Company::factory()->count(2)->create();
});

/**
 * Build a non-superuser caller pinned to company A with the requested
 * view permissions. Mirrors HttpCrossCompanyLeakTest's helper so the
 * caller shape is identical across both suites.
 */
function advancedSearchCallerScopedToCompanyA(array $viewPermissionKeys): User
{
    $permissions = [];
    foreach ($viewPermissionKeys as $key) {
        $permissions[$key.'.view'] = '1';
    }

    return test()->companyA->users()->save(
        User::factory()->make(['permissions' => json_encode($permissions)])
    );
}

function idsFromResponse(string $endpoint, array $query, User $caller): array
{
    return collect(
        test()->actingAsForApi($caller)
            ->getJson($endpoint.'?'.http_build_query($query))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
}

// ----- Users -----

test('users location filter cannot see other company user under strict fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $location = Location::factory()->create();
    $this->companyB->users()->save(
        User::factory()->make(['location_id' => $location->id, 'first_name' => 'Hidden'])
    );
    $caller = advancedSearchCallerScopedToCompanyA(['users']);

    $ids = idsFromResponse(route('api.users.index'), [
        'filter' => json_encode(['location' => (string) $location->id]),
    ], $caller);

    $this->assertNotContains(
        User::where('first_name', 'Hidden')->value('id'),
        $ids,
        'Company B user at the filtered location leaked to a company A caller under strict FMCS.',
    );
});

test('users location filter cannot see other company user under floater fmcs', function () {
    $this->settings->enableFloaterMode();

    $location = Location::factory()->create();
    $this->companyB->users()->save(
        User::factory()->make(['location_id' => $location->id, 'first_name' => 'Hidden'])
    );
    $caller = advancedSearchCallerScopedToCompanyA(['users']);

    $ids = idsFromResponse(route('api.users.index'), [
        'filter' => json_encode(['location' => (string) $location->id]),
    ], $caller);

    $this->assertNotContains(
        User::where('first_name', 'Hidden')->value('id'),
        $ids,
        'Company B user at the filtered location leaked to a company A caller under floater FMCS.',
    );
});

test('users companies filter cannot name other company under strict fmcs', function () {
    // The companies filter runs through the company_user pivot via
    // applyCustomFilter. A caller in company A asking for company B
    // explicitly should still see zero rows because the base pivot
    // scope limits the universe to users in company A.
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $this->companyB->users()->save(User::factory()->make(['first_name' => 'Hidden']));
    $caller = advancedSearchCallerScopedToCompanyA(['users']);

    $ids = idsFromResponse(route('api.users.index'), [
        'filter' => json_encode(['companies' => (string) $this->companyB->id]),
    ], $caller);

    $this->assertNotContains(
        User::where('first_name', 'Hidden')->value('id'),
        $ids,
        'Hostile companies=B filter leaked a company B user to a company A caller.',
    );
});

test('users location filter cannot see cross company user under location scoping', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $location = Location::factory()->create();
    $this->companyB->users()->save(
        User::factory()->make(['location_id' => $location->id, 'first_name' => 'Hidden'])
    );
    $caller = advancedSearchCallerScopedToCompanyA(['users']);

    $ids = idsFromResponse(route('api.users.index'), [
        'filter' => json_encode(['location' => (string) $location->id]),
    ], $caller);

    $this->assertNotContains(
        User::where('first_name', 'Hidden')->value('id'),
        $ids,
        'Company B user leaked to a company A caller under location-scoped FMCS.',
    );
});

// ----- Hardware (Asset) -----

test('hardware company filter cannot name other company under strict fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $hiddenAsset = Asset::factory()->for($this->companyB)->create();
    $caller = advancedSearchCallerScopedToCompanyA(['assets']);

    $ids = idsFromResponse(route('api.assets.index'), [
        'filter' => json_encode(['company' => (string) $this->companyB->id]),
    ], $caller);

    $this->assertNotContains(
        $hiddenAsset->id,
        $ids,
        'Hostile company=B filter leaked a company B asset to a company A caller under strict FMCS.',
    );
});

test('hardware company filter cannot name other company under floater fmcs', function () {
    $this->settings->enableFloaterMode();

    $hiddenAsset = Asset::factory()->for($this->companyB)->create();
    $caller = advancedSearchCallerScopedToCompanyA(['assets']);

    $ids = idsFromResponse(route('api.assets.index'), [
        'filter' => json_encode(['company' => (string) $this->companyB->id]),
    ], $caller);

    $this->assertNotContains(
        $hiddenAsset->id,
        $ids,
        'Hostile company=B filter leaked a company B asset to a company A caller under floater FMCS.',
    );
});

test('hardware location filter cannot see other company asset under strict fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $location = Location::factory()->create();
    $hiddenAsset = Asset::factory()->for($this->companyB)->create(['location_id' => $location->id]);
    $caller = advancedSearchCallerScopedToCompanyA(['assets']);

    $ids = idsFromResponse(route('api.assets.index'), [
        'filter' => json_encode(['location' => (string) $location->id]),
    ], $caller);

    $this->assertNotContains(
        $hiddenAsset->id,
        $ids,
        'Company B asset at the filtered location leaked to a company A caller under strict FMCS.',
    );
});

test('hardware location filter cannot see cross company asset under location scoping', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $location = Location::factory()->create();
    $hiddenAsset = Asset::factory()->for($this->companyB)->create(['location_id' => $location->id]);
    $caller = advancedSearchCallerScopedToCompanyA(['assets']);

    $ids = idsFromResponse(route('api.assets.index'), [
        'filter' => json_encode(['location' => (string) $location->id]),
    ], $caller);

    $this->assertNotContains(
        $hiddenAsset->id,
        $ids,
        'Company B asset leaked to a company A caller under location-scoped FMCS.',
    );
});
