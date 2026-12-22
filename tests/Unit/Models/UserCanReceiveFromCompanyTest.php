<?php

/**
 * Pins User::canReceiveFromCompany() — the User-target branch of the FMCS
 * checkout rules in CompanyableTrait::canCheckoutTo(). Originally this method
 * returned true unconditionally for null-company items, which broke parity with
 * the asset/location branch: non-floater mode should restrict null-company
 * items to null-company users (flagged in PR review by @uberbrady on #19200).
 */

namespace Tests\Unit\Models;

use App\Models\Company;
use App\Models\User;

test('uncompanied item to uncompanied user is always allowed', function () {
    $this->settings->disableFloaterMode();
    $user = User::factory()->create();
    $user->companies()->sync([]);

    expect($user->canReceiveFromCompany(null))->toBeTrue();
});

test('uncompanied item to companied user is blocked without floater mode', function () {
    $this->settings->disableFloaterMode();
    $company = Company::factory()->create();
    $user = $company->users()->save(User::factory()->create());

    expect($user->canReceiveFromCompany(null))->toBeFalse();
});

test('uncompanied item to companied user is allowed with floater mode', function () {
    $this->settings->enableFloaterMode();
    $company = Company::factory()->create();
    $user = $company->users()->save(User::factory()->create());

    expect($user->canReceiveFromCompany(null))->toBeTrue();
});

test('companied item to uncompanied user is blocked without floater mode', function () {
    $this->settings->disableFloaterMode();
    $company = Company::factory()->create();
    $user = User::factory()->create();
    $user->companies()->sync([]);

    expect($user->canReceiveFromCompany($company->id))->toBeFalse();
});

test('companied item to uncompanied user is allowed with floater mode', function () {
    $this->settings->enableFloaterMode();
    $company = Company::factory()->create();
    $user = User::factory()->create();
    $user->companies()->sync([]);

    expect($user->canReceiveFromCompany($company->id))->toBeTrue();
});

test('companied item to matching companied user is allowed', function () {
    $this->settings->disableFloaterMode();
    $company = Company::factory()->create();
    $user = $company->users()->save(User::factory()->create());

    expect($user->canReceiveFromCompany($company->id))->toBeTrue();
});

test('companied item to non matching companied user is blocked', function () {
    $this->settings->enableFloaterMode(); // even with floater mode on, a companied user is restricted to their own pivot
    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();
    $user = $companyA->users()->save(User::factory()->create());

    expect($user->canReceiveFromCompany($companyB->id))->toBeFalse();
});
