<?php

namespace Tests\Unit\Models\Company;

use App\Models\Company;
use App\Models\User;

test('a company can have users', function () {
    $company = Company::factory()->create();
    User::factory()->forCompany($company)->create();

    expect($company->users)->toHaveCount(1);
});

test('get ids for current user returns requested ids when no auth user', function () {
    // Regression for #19949: CLI contexts (snipeit:import, scheduled
    // tasks) run without an auth user. The gate must not crash on
    // $current_user->isSuperUser() when auth()->user() is null.
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    expect(auth()->user())->toBeNull();
    expect(Company::getIdsForCurrentUser([$companyA->id, $companyB->id]))->toBe([$companyA->id, $companyB->id]);
});

test('get ids for current user returns requested ids for superuser', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $this->actingAs(User::factory()->superuser()->create());

    expect(Company::getIdsForCurrentUser([$companyA->id, $companyB->id]))->toBe([$companyA->id, $companyB->id]);
});

test('get ids for current user filters to pivot memberships for non superusers', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB, $companyC] = Company::factory()->count(3)->create();

    $user = User::factory()->create();
    $user->companies()->attach([$companyA->id, $companyB->id]);
    $this->actingAs($user);

    expect(Company::getIdsForCurrentUser([$companyA->id, $companyB->id, $companyC->id]))->toEqualCanonicalizing([$companyA->id, $companyB->id]);
});
