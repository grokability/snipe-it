<?php

use App\Models\Company;
use App\Models\User;

/**
 * Regression coverage for GHSA-j6gg-v2q8-qmgg.
 *
 * The rename of users.company_id to users.legacy_company_id (migration
 * 2026_07_10_000001) silently disabled the User-target branch of
 * Company::isCurrentUserHasAccess() by way of the
 * Schema::hasColumn($table, 'company_id') early-return at the top of the
 * method. hasColumn returned false for every User target and short-
 * circuited the function to `return true` before the per-target check
 * further down could fire. That per-target check exists specifically as
 * the back-patch for the #19187 bypass, so its silent neutering is a
 * defense-in-depth regression.
 *
 * The primary control for User targets is CompanyableScope on User: a
 * standard User::find() through the normal query path filters foreign-
 * company rows at SQL, so the standard controllers never reach the
 * broken policy check. The reachable exposure is a User instance
 * obtained via withoutGlobalScopes() (or via a raw hydration path) and
 * then run through the policy layer. The policy's Company gate must
 * still deny cross-tenant access on its own, independent of whether the
 * query scope filtered it out first.
 *
 * These tests exercise Company::isCurrentUserHasAccess() directly, with
 * a foreign-company User target the caller has explicitly bypassed the
 * global scope to obtain. That is the exact defense-in-depth surface
 * the schema rename opened, and pinning it here prevents any future
 * caller (SCIM sync, an eager-loaded relation, a raw-hydration path)
 * from silently reopening it.
 */
beforeEach(function () {
    [$this->companyA, $this->companyB] = Company::factory()->count(2)->create();
});

function assertUserTargetAccess(bool $expected, $target, string $context): void
{
    $actual = Company::isCurrentUserHasAccess($target);
    expect($actual)->toBe($expected, $context.' (expected '.($expected ? 'ALLOWED' : 'BLOCKED').', got '.($actual ? 'ALLOWED' : 'BLOCKED').')');
}

function actAsCompanyA(): User
{
    $actor = test()->companyA->users()->save(User::factory()->make());
    test()->actingAs($actor);

    return $actor;
}

function crossCompanyUserFetchedUnscoped(Company $company): User
{
    $target = $company->users()->save(User::factory()->make());

    // The reachable surface: a caller that bypasses CompanyableScope to
    // obtain a foreign-company User (SCIM path, eager relation loaded
    // withoutGlobalScopes(), raw hydration) and then hands the object
    // to the policy layer.
    return User::withoutGlobalScopes()->find($target->id);
}

// -----------------------------------------------------------------
// FMCS off. The gate short-circuits to true regardless, so cross-
// company User targets are ALLOWED. This is baseline non-FMCS
// behavior and must not regress.
// -----------------------------------------------------------------

test('fmcs off cross company user target allowed', function () {
    $this->settings->disableMultipleFullCompanySupport();
    actAsCompanyA();

    $target = crossCompanyUserFetchedUnscoped($this->companyB);

    assertUserTargetAccess(true, $target, 'FMCS off, Company A actor, cross-company User target');
});

// -----------------------------------------------------------------
// FMCS on, STRICT (floater off).
//
// A Company A actor must not be able to authorize on a Company B
// User instance, even when that instance was obtained via
// withoutGlobalScopes() (i.e. the query scope did not filter it out).
// This is the exact GHSA-j6gg-v2q8-qmgg surface.
// -----------------------------------------------------------------

test('strict actor blocked from cross company user target', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    actAsCompanyA();

    $target = crossCompanyUserFetchedUnscoped($this->companyB);

    assertUserTargetAccess(false, $target, 'Strict FMCS, Company A actor, cross-company User via withoutGlobalScopes');
});

test('strict actor allowed own company user target', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    actAsCompanyA();

    $target = $this->companyA->users()->save(User::factory()->make());

    assertUserTargetAccess(true, $target, 'Strict FMCS, Company A actor, in-company User target');
});

// -----------------------------------------------------------------
// FMCS on, FLOATER MODE.
//
// Floater semantics on Users mirror the User scope: null-pivot
// Users are floaters (visible to everyone), and a company-scoped
// caller sees their own pivot + floaters. A pivoted-to-Company-B
// target is not visible to a Company A caller under floater either.
// -----------------------------------------------------------------

test('floater actor blocked from cross company user target', function () {
    $this->settings->enableFloaterMode();
    actAsCompanyA();

    $target = crossCompanyUserFetchedUnscoped($this->companyB);

    assertUserTargetAccess(false, $target, 'Floater FMCS, Company A actor, cross-company User via withoutGlobalScopes');
});

test('floater actor allowed null pivot user target', function () {
    $this->settings->enableFloaterMode();
    actAsCompanyA();

    $target = User::factory()->create();
    $target->companies()->sync([]);

    assertUserTargetAccess(true, $target, 'Floater FMCS, Company A actor, null-pivot User target should be a floater');
});

// -----------------------------------------------------------------
// Regression guards. Superuser bypass and unauthenticated behavior
// must be untouched by the User-target hasColumn fix.
// -----------------------------------------------------------------

test('superuser bypasses gate for cross company user target', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $superuser = User::factory()->superuser()->create();
    $this->actingAs($superuser);

    $target = crossCompanyUserFetchedUnscoped($this->companyB);

    assertUserTargetAccess(true, $target, 'Superusers bypass FMCS unconditionally, including for User targets');
});

test('unauthenticated denied for user target', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $target = $this->companyB->users()->save(User::factory()->make());

    assertUserTargetAccess(false, $target, 'Unauthenticated request, User target must be denied');
});
