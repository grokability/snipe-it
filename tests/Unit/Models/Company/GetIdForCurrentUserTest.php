<?php

namespace Tests\Unit\Models\Company;

use App\Models\Company;
use App\Models\User;
use Illuminate\Validation\ValidationException;

test('returns provided value when full company support disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    $this->actingAs(User::factory()->create());
    expect(Company::getIdForCurrentUser(1000))->toEqual(1000);
});

test('returns provided value for super users when full company support enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs(User::factory()->superuser()->create());
    expect(Company::getIdForCurrentUser(2000))->toEqual(2000);
});

test('throws when non super user submits company they do not belong to', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $company = Company::factory()->create(['id' => 2000]);
    $this->actingAs(User::factory()->forCompany($company)->create());
    test()->expectException(ValidationException::class);
    Company::getIdForCurrentUser(1000);
});

test('returns null for non super user without company id when full company support enabled', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $this->actingAs(User::factory()->withoutCompany()->create());
    expect(Company::getIdForCurrentUser(1000))->toBeNull();
});
