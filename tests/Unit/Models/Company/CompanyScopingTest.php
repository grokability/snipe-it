<?php

namespace Tests\Unit\Models\Company;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Department;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Maintenance;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

function assertCanSee(Model $model)
{
    expect(get_class($model)::all()->contains($model))->toBeTrue('User was not able to see expected model');
}

function assertCannotSee(Model $model)
{
    expect(get_class($model)::all()->contains($model))->toBeFalse('User was able to see model from a different company');
}

/**
 * Every companyable model that stores its own company_id on a real
 * column AND is unconditionally tenant-scoped under FMCS. Adding a
 * model to this list runs the whole DataProvider matrix against it.
 *
 * Users are covered by 'user scoping matrix' (pivot semantics).
 * Company, Actionlog, and ConsumableAssignment are companyable but
 * not first-class list targets so they're out of scope for the
 * provider matrix.
 *
 * Location is DELIBERATELY excluded: location scoping under FMCS is
 * opt-in via the scope_locations_fmcs setting (off by default), so
 * Location does not share the same strict/floater matrix as the
 * always-scoped models. Location's own coverage lives in
 * tests/Feature/Fmcs/LocationScopingSettingTest.php and
 * tests/Feature/Locations/Api/LocationsFmcsScopingTest.php.
 */
dataset('models', function () {
    return [
        'Accessories' => [Accessory::class],
        'Assets' => [Asset::class],
        'Components' => [Component::class],
        'Consumables' => [Consumable::class],
        'Departments' => [Department::class],
        'Licenses' => [License::class],
    ];
});

test('company scoping', function (string $model) {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $modelA = $model::factory()->for($companyA)->create();
    $modelB = $model::factory()->for($companyB)->create();

    $superUser = $companyA->users()->save(User::factory()->superuser()->make());
    $userInCompanyA = $companyA->users()->save(User::factory()->make());
    $userInCompanyB = $companyB->users()->save(User::factory()->make());

    $this->settings->disableMultipleFullCompanySupport();

    $this->actingAs($superUser);
    assertCanSee($modelA);
    assertCanSee($modelB);

    $this->actingAs($userInCompanyA);
    assertCanSee($modelA);
    assertCanSee($modelB);

    $this->actingAs($userInCompanyB);
    assertCanSee($modelA);
    assertCanSee($modelB);

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($superUser);
    assertCanSee($modelA);
    assertCanSee($modelB);

    $this->actingAs($userInCompanyA);
    assertCanSee($modelA);
    assertCannotSee($modelB);

    $this->actingAs($userInCompanyB);
    assertCannotSee($modelA);
    assertCanSee($modelB);
})->with('models');

test('maintenance company scoping', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $maintenanceForCompanyA = Maintenance::factory()->for(Asset::factory()->for($companyA))->create();
    $maintenanceForCompanyB = Maintenance::factory()->for(Asset::factory()->for($companyB))->create();

    $superUser = $companyA->users()->save(User::factory()->superuser()->make());
    $userInCompanyA = $companyA->users()->save(User::factory()->make());
    $userInCompanyB = $companyB->users()->save(User::factory()->make());

    $this->settings->disableMultipleFullCompanySupport();

    $this->actingAs($superUser);
    assertCanSee($maintenanceForCompanyA);
    assertCanSee($maintenanceForCompanyB);

    $this->actingAs($userInCompanyA);
    assertCanSee($maintenanceForCompanyA);
    assertCanSee($maintenanceForCompanyB);

    $this->actingAs($userInCompanyB);
    assertCanSee($maintenanceForCompanyA);
    assertCanSee($maintenanceForCompanyB);

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($superUser);
    assertCanSee($maintenanceForCompanyA);
    assertCanSee($maintenanceForCompanyB);

    $this->actingAs($userInCompanyA);
    assertCanSee($maintenanceForCompanyA);
    assertCannotSee($maintenanceForCompanyB);

    $this->actingAs($userInCompanyB);
    assertCannotSee($maintenanceForCompanyA);
    assertCanSee($maintenanceForCompanyB);
});

test('license seat company scoping', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $licenseSeatA = LicenseSeat::factory()->for(Asset::factory()->for($companyA))->create();
    $licenseSeatB = LicenseSeat::factory()->for(Asset::factory()->for($companyB))->create();

    $superUser = $companyA->users()->save(User::factory()->superuser()->make());
    $userInCompanyA = $companyA->users()->save(User::factory()->make());
    $userInCompanyB = $companyB->users()->save(User::factory()->make());

    $this->settings->disableMultipleFullCompanySupport();

    $this->actingAs($superUser);
    assertCanSee($licenseSeatA);
    assertCanSee($licenseSeatB);

    $this->actingAs($userInCompanyA);
    assertCanSee($licenseSeatA);
    assertCanSee($licenseSeatB);

    $this->actingAs($userInCompanyB);
    assertCanSee($licenseSeatA);
    assertCanSee($licenseSeatB);

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($superUser);
    assertCanSee($licenseSeatA);
    assertCanSee($licenseSeatB);

    $this->actingAs($userInCompanyA);
    assertCanSee($licenseSeatA);
    assertCannotSee($licenseSeatB);

    $this->actingAs($userInCompanyB);
    assertCannotSee($licenseSeatA);
    assertCanSee($licenseSeatB);
});

test('company user cannot see null company items in strict mode', function (string $model) {
    $company = Company::factory()->create();
    $nullCompanyItem = $model::factory()->create(['company_id' => null]);
    $companyItem = $model::factory()->for($company)->create();
    $companyUser = $company->users()->save(User::factory()->make());

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($companyUser);
    assertCannotSee($nullCompanyItem);
    assertCanSee($companyItem);
})->with('models');

test('company user can see null company items in floater mode', function (string $model) {
    $company = Company::factory()->create();
    $nullCompanyItem = $model::factory()->create(['company_id' => null]);
    $companyItem = $model::factory()->for($company)->create();
    $companyUser = $company->users()->save(User::factory()->make());

    $this->settings->enableFloaterMode();

    $this->actingAs($companyUser);
    assertCanSee($nullCompanyItem);
    assertCanSee($companyItem);
})->with('models');

test('null company user cannot see company items in strict mode', function (string $model) {
    $company = Company::factory()->create();
    $nullCompanyItem = $model::factory()->create(['company_id' => null]);
    $companyItem = $model::factory()->for($company)->create();
    $nullCompanyUser = User::factory()->withoutCompany()->create();

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($nullCompanyUser);
    assertCanSee($nullCompanyItem);
    assertCannotSee($companyItem);
})->with('models');

test('null company user can see all items in floater mode', function (string $model) {
    $company = Company::factory()->create();
    $nullCompanyItem = $model::factory()->create(['company_id' => null]);
    $companyItem = $model::factory()->for($company)->create();
    $nullCompanyUser = User::factory()->withoutCompany()->create();

    $this->settings->enableFloaterMode();

    $this->actingAs($nullCompanyUser);
    assertCanSee($nullCompanyItem);
    assertCanSee($companyItem);
})->with('models');

/**
 * FMCS + floaters on: null-company users are visible to a
 * company-scoped caller. This mirrors the item-level floater rule
 * documented at https://snipe-it.readme.io/docs/multi-tenancy-ish and
 * is required so checkout dropdowns can offer floater users as valid
 * targets under the "items from any company can be checked out to
 * targets with no company assignment" policy.
 */
test('company scoped user can see null company users in floater mode', function () {
    $company = Company::factory()->create();
    $companyUser = $company->users()->save(User::factory()->make());
    $nullCompanyUser = User::factory()->withoutCompany()->create();

    $this->settings->enableFloaterMode();

    $this->actingAs($companyUser);
    assertCanSee($nullCompanyUser);
});

test('company scoped user cannot see null company users in strict mode', function () {
    $company = Company::factory()->create();
    $companyUser = $company->users()->save(User::factory()->make());
    $nullCompanyUser = User::factory()->withoutCompany()->create();

    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($companyUser);
    assertCannotSee($nullCompanyUser);
});

/**
 * Floater callers are unrestricted, so they see everyone (their own
 * kind and every company-scoped user). Superuser bypass is handled
 * upstream in scopeCompanyables.
 */
test('null company user can see null company users in floater mode', function () {
    $company = Company::factory()->create();
    $companyUser = $company->users()->save(User::factory()->make());
    $nullCompanyCaller = User::factory()->withoutCompany()->create();
    $anotherNullCompanyUser = User::factory()->withoutCompany()->create();

    $this->settings->enableFloaterMode();

    $this->actingAs($nullCompanyCaller);
    assertCanSee($anotherNullCompanyUser);
    assertCanSee($companyUser);
});

/**
 * Regression pin for support ticket 56305. A company A caller under
 * FMCS + floater mode sees users in their own pivot companies AND
 * null-company (floater) users, but NEVER users pivoted only to
 * OTHER companies. Root cause of the ticket was that
 * `orWhereDoesntHave('companies')` in the floater branch had the
 * companies-table CompanyableScope applied recursively to its
 * subquery, so a user pivoted only to out-of-scope companies looked
 * pivot-less and slipped through as an apparent floater. Fix reads
 * the company_user pivot directly (see Company.php around line 610).
 */
test('company scoped user cannot see other companies users in floater mode', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $companyACaller = $companyA->users()->save(User::factory()->make());
    $companyAPeer = $companyA->users()->save(User::factory()->make());
    $companyBUser = $companyB->users()->save(User::factory()->make());
    $floaterUser = User::factory()->withoutCompany()->create();

    $this->settings->enableFloaterMode();

    $this->actingAs($companyACaller);
    assertCanSee($companyAPeer);
    assertCanSee($floaterUser);
    assertCannotSee($companyBUser);
});

/**
 * Adversarial matrix for User scoping. Users use pivot semantics
 * (company_user) rather than a company_id column, so the item-oriented
 * DataProvider tests above don't cover them. This method exercises
 * every caller x FMCS mode combination so any recursive-scope leak or
 * policy drift lights up here rather than in production. See the
 * "FMCS changes require adversarial cross-company negative tests"
 * memory rule for the checklist that produced this.
 *
 * Callers:
 *   - company-scoped non-superuser
 *   - null-company non-superuser (floater caller)
 *   - superuser
 * Modes:
 *   - FMCS off
 *   - FMCS on, floater off (strict)
 *   - FMCS on, floater on
 */
test('user scoping matrix', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $superuser = $companyA->users()->save(User::factory()->superuser()->make());
    $callerInA = $companyA->users()->save(User::factory()->make());
    $callerFloater = User::factory()->withoutCompany()->create();
    $peerInA = $companyA->users()->save(User::factory()->make());
    $userInB = $companyB->users()->save(User::factory()->make());
    $floater = User::factory()->withoutCompany()->create();

    // FMCS off: everyone sees everyone regardless of caller.
    $this->settings->disableMultipleFullCompanySupport();

    foreach ([$superuser, $callerInA, $callerFloater] as $caller) {
        $this->actingAs($caller);
        Company::flushCompanyIdsCache();
        assertCanSee($peerInA);
        assertCanSee($userInB);
        assertCanSee($floater);
    }

    // FMCS on, floater off (strict): company-scoped caller sees only
    // their pivot companies. Floater caller sees only other floaters.
    // Superuser sees everyone.
    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs($superuser);
    Company::flushCompanyIdsCache();
    assertCanSee($peerInA);
    assertCanSee($userInB);
    assertCanSee($floater);

    $this->actingAs($callerInA);
    Company::flushCompanyIdsCache();
    assertCanSee($peerInA);
    assertCannotSee($userInB);
    assertCannotSee($floater);

    $this->actingAs($callerFloater);
    Company::flushCompanyIdsCache();
    assertCannotSee($peerInA);
    assertCannotSee($userInB);
    assertCanSee($floater);

    // FMCS on, floater on: company-scoped caller sees their own pivot
    // companies AND null-company (floater) users, matching the docs at
    // https://snipe-it.readme.io/docs/multi-tenancy-ish. They still do
    // NOT see users pivoted to other companies (that was the ticket 56305
    // regression). Floater caller sees everyone. Superuser sees everyone.
    $this->settings->enableFloaterMode();

    $this->actingAs($superuser);
    Company::flushCompanyIdsCache();
    assertCanSee($peerInA);
    assertCanSee($userInB);
    assertCanSee($floater);

    $this->actingAs($callerInA);
    Company::flushCompanyIdsCache();
    assertCanSee($peerInA);
    assertCannotSee($userInB);
    assertCanSee($floater);

    // A floater caller is "unrestricted" and sees everyone.
    $this->actingAs($callerFloater);
    Company::flushCompanyIdsCache();
    assertCanSee($peerInA);
    assertCanSee($userInB);
    assertCanSee($floater);
});
