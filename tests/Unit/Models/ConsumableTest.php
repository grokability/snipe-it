<?php

namespace Tests\Unit\Models;

use App\Models\Company;
use App\Models\Consumable;
use App\Models\User;

test('percent remaining returns one hundred when nothing is checked out', function () {
    $consumable = new Consumable([
        'qty' => 25,
    ]);
    $consumable->consumables_users_count = 0;

    expect($consumable->percentRemaining())->toEqual(100);
});

test('percent remaining returns expected value when partially checked out', function () {
    $consumable = new Consumable([
        'qty' => 20,
    ]);
    $consumable->consumables_users_count = 5;

    expect($consumable->percentRemaining())->toEqual(75.0);
});

test('percent remaining can go negative when checked out exceeds quantity', function () {
    $consumable = new Consumable([
        'qty' => 3,
    ]);
    $consumable->consumables_users_count = 5;

    expect($consumable->percentRemaining())->toEqualWithDelta(-66.66666666666667, 0.0000000001);
});

test('num checked out does not scope by company', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $userInCompanyB = User::factory()->forCompany($companyB)->create();

    $consumableForCompanyA = Consumable::factory()
        ->for($companyA)
        // this can happen if FMCS was toggled on after checkouts
        ->checkedOutToUser($userInCompanyB)
        ->checkedOutToUser($userInCompanyB)
        ->create(['qty' => 3]);

    $this->actingAs(User::factory()->superuser()->create());
    expect($consumableForCompanyA->fresh()->numCheckedOut())->toEqual(2);

    $this->actingAs(User::factory()->admin()->forCompany($companyA)->create());
    expect($consumableForCompanyA->fresh()->numCheckedOut())->toEqual(2);

    $this->actingAs(User::factory()->forCompany($companyA)->create());
    expect($consumableForCompanyA->fresh()->numCheckedOut())->toEqual(2);
});

test('last order defaults falls back to default purchase cost when order item price is null', function () {
    // The HasOrders created hook writes an initial OrderItem with price=null
    // for stocked items. Without a fallback, the single-item lastOrderDefaults
    // reads blank while the batch lastUnitCostsFor returns the template default
    // for the same row. Both should surface default_purchase_cost.
    $consumable = Consumable::factory()->create([
        'default_purchase_cost' => '7.50',
        'qty' => 5,
    ]);
    expect($consumable->orderItems()->sole()->price)->toBeNull('baseline: auto-created OrderItem has null price');

    $defaults = $consumable->fresh()->lastOrderDefaults();

    expect((float) $defaults['unit_cost'])->toBe(7.50);
});

test('last order defaults prefers order item price over default when both present', function () {
    // When the OrderItem has a concrete price, it beats the parent
    // default. The "last supplier/price they actually paid" is more
    // authoritative than the template default.
    $consumable = Consumable::factory()->create([
        'default_purchase_cost' => '7.50',
        'qty' => 5,
    ]);
    $consumable->orderItems()->sole()->update(['price' => 1.37]);

    $defaults = $consumable->fresh()->lastOrderDefaults();

    expect((float) $defaults['unit_cost'])->toBe(1.37);
});
