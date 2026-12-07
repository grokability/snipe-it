<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\User;

// -----------------------------------------------------------------------
// Helpers
// -----------------------------------------------------------------------

function userWithNoCompany(): User
{
    return User::factory()->viewLocationHistory()->createUsers()->withoutCompany()->create();
}

function indexIds(User $user): array
{
    return collect(
        test()->actingAsForApi($user)
            ->getJson(route('api.locations.index', ['limit' => 500]))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
}

function selectlistIds(User $user): array
{
    return collect(
        test()->actingAsForApi($user)
            ->getJson(route('api.locations.selectlist', ['limit' => 500]))
            ->assertOk()
            ->json('results')
    )->pluck('id')->all();
}

/**
 * Verifies FMCS scoping rules for the location index and selectlist endpoints.
 *
 * Location scoping under FMCS is opt-in via the scope_locations_fmcs
 * setting. That setting is off by default (has been since it was added
 * in 2023_02_27_092130_add_scope_locations_setting), which reflects the
 * install-time reality that most installs want Locations shared across
 * tenants. Company::scopeCompanyablesDirectly() honors the setting for
 * the locations table so read-side scope semantics match the write-side
 * gate on LocationsController::store and the checkout-time gate in
 * CompanyableTrait::canCheckoutTo() (both of which have honored the
 * setting since they were added).
 *
 * Rules under test:
 *  1. FMCS OFF → all locations visible to any authorized user (baseline)
 *  2. FMCS ON, scope_locations_fmcs OFF → all locations visible regardless of company
 *  3. FMCS ON, scope_locations_fmcs ON, user has companies → only same-company locations visible
 *  4. FMCS ON, scope_locations_fmcs ON, user has companies → null-company locations NOT visible
 *  5. FMCS ON, scope_locations_fmcs ON, user has NO companies → only null-company locations visible
 *  6. FMCS ON, scope_locations_fmcs ON, user has NO companies → company-scoped locations NOT visible
 *
 * Rules 3-6 gate on scope_locations_fmcs = 1 because opting into
 * location scoping under FMCS is what enables tenant isolation for the
 * locations table. Without it, Snipe-IT treats locations as global
 * config records shared across every tenant.
 */
// -----------------------------------------------------------------------
// FMCS OFF (baseline)
// -----------------------------------------------------------------------

test('fmcs off user sees all locations on index', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $locationA = Location::factory()->create(['company_id' => $companyA->id]);
    $locationB = Location::factory()->create(['company_id' => $companyB->id]);
    $locationNull = Location::factory()->create(['company_id' => null]);

    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($companyA)->create();
    $ids = indexIds($user);

    $this->assertContains($locationA->id, $ids, 'Own-company location should be visible');
    $this->assertContains($locationB->id, $ids, 'Other-company location should be visible when FMCS off');
    $this->assertContains($locationNull->id, $ids, 'Null-company location should be visible when FMCS off');
});

test('fmcs off user sees all locations on selectlist', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $locationA = Location::factory()->create(['company_id' => $companyA->id]);
    $locationB = Location::factory()->create(['company_id' => $companyB->id]);
    $locationNull = Location::factory()->create(['company_id' => null]);

    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($companyA)->create();
    $ids = selectlistIds($user);

    $this->assertContains($locationA->id, $ids, 'Own-company location should be in selectlist');
    $this->assertContains($locationB->id, $ids, 'Other-company location should be in selectlist when FMCS off');
    $this->assertContains($locationNull->id, $ids, 'Null-company location should be in selectlist when FMCS off');
});

// -----------------------------------------------------------------------
// FMCS ON, scope_locations_fmcs OFF (default) — locations stay shared
// -----------------------------------------------------------------------

test('fmcs on location scoping off user sees all locations on index', function () {
    // The customer FD-57180 configuration: FMCS on, location scoping
    // off, floater off. All locations must be visible to a scoped
    // admin because they've opted out of location-level tenant
    // isolation via the setting.
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $locationA = Location::factory()->create(['company_id' => $companyA->id]);
    $locationB = Location::factory()->create(['company_id' => $companyB->id]);
    $locationNull = Location::factory()->create(['company_id' => null]);

    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($companyA)->create();
    $ids = indexIds($user);

    $this->assertContains($locationA->id, $ids, 'Own-company location should be visible');
    $this->assertContains($locationB->id, $ids, 'Other-company location should be visible when scope_locations_fmcs off');
    $this->assertContains($locationNull->id, $ids, 'Null-company location should be visible when scope_locations_fmcs off');
});

test('fmcs on location scoping off user sees all locations on selectlist', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $locationA = Location::factory()->create(['company_id' => $companyA->id]);
    $locationB = Location::factory()->create(['company_id' => $companyB->id]);
    $locationNull = Location::factory()->create(['company_id' => null]);

    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($companyA)->create();
    $ids = selectlistIds($user);

    $this->assertContains($locationA->id, $ids, 'Own-company location should be in selectlist');
    $this->assertContains($locationB->id, $ids, 'Other-company location should be in selectlist when scope_locations_fmcs off');
    $this->assertContains($locationNull->id, $ids, 'Null-company location should be in selectlist when scope_locations_fmcs off');
});

// -----------------------------------------------------------------------
// FMCS ON, scope_locations_fmcs ON — user WITH companies
// -----------------------------------------------------------------------

test('fmcs on user with company sees own company location on index', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $company = Company::factory()->create();
    $location = Location::factory()->create(['company_id' => $company->id]);
    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($company)->create();

    $this->assertContains($location->id, indexIds($user), 'Location in same company should be visible');
});

test('fmcs on user with company cannot see other company location on index', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $locationB = Location::factory()->create(['company_id' => $companyB->id]);
    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($companyA)->create();

    $this->assertNotContains($locationB->id, indexIds($user), 'Location in a different company should not be visible');
});

test('fmcs on user with company cannot see null company location on index', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $company = Company::factory()->create();
    $locationNull = Location::factory()->create(['company_id' => null]);
    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($company)->create();

    $this->assertNotContains($locationNull->id, indexIds($user), 'Location with no company should not be visible to company-scoped user in strict mode');
});

test('fmcs on user with company sees own company location on selectlist', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $company = Company::factory()->create();
    $location = Location::factory()->create(['company_id' => $company->id]);
    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($company)->create();

    $this->assertContains($location->id, selectlistIds($user), 'Location in same company should appear in selectlist');
});

test('fmcs on user with company cannot see other company location on selectlist', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $locationB = Location::factory()->create(['company_id' => $companyB->id]);
    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($companyA)->create();

    $this->assertNotContains($locationB->id, selectlistIds($user), 'Location in a different company should not appear in selectlist');
});

test('fmcs on user with company cannot see null company location on selectlist', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $company = Company::factory()->create();
    $locationNull = Location::factory()->create(['company_id' => null]);
    $user = User::factory()->viewLocationHistory()->createUsers()->forCompany($company)->create();

    $this->assertNotContains($locationNull->id, selectlistIds($user), 'Location with no company should not appear in selectlist for company-scoped user in strict mode');
});

// -----------------------------------------------------------------------
// FMCS ON, scope_locations_fmcs ON — user with NO companies
// -----------------------------------------------------------------------

test('fmcs on user with no company sees null company locations on index', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $locationNull = Location::factory()->create(['company_id' => null]);
    $user = userWithNoCompany();

    $this->assertContains($locationNull->id, indexIds($user), 'Location with no company should be visible to user with no company');
});

test('fmcs on user with no company cannot see company locations on index', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $company = Company::factory()->create();
    $location = Location::factory()->create(['company_id' => $company->id]);
    $user = userWithNoCompany();

    $this->assertNotContains($location->id, indexIds($user), 'Location with a company should not be visible to user with no company');
});

test('fmcs on user with no company sees null company locations on selectlist', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $locationNull = Location::factory()->create(['company_id' => null]);
    $user = userWithNoCompany();

    $this->assertContains($locationNull->id, selectlistIds($user), 'Location with no company should appear in selectlist for user with no company');
});

test('fmcs on user with no company cannot see company locations on selectlist', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $this->settings->disableFloaterMode();

    $company = Company::factory()->create();
    $location = Location::factory()->create(['company_id' => $company->id]);
    $user = userWithNoCompany();

    $this->assertNotContains($location->id, selectlistIds($user), 'Location with a company should not appear in selectlist for user with no company');
});
