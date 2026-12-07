<?php

use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\Consumable;
use App\Models\User;

/**
 * Consumable is a first-class checkoutable, so it now participates in
 * the Requestable trait's user-facing flow the same way Accessory does.
 * Coverage mirrors AccessoryRequestTest and adds cross-company FMCS
 * negative cases per the adversarial-tests rule.
 */
test('requestable index lists requestable consumables', function () {
    // The consumables tab on /account/requestable is now
    // API-backed via api.consumables.requestable. See the sibling
    // AccessoryRequestTest for the shell-page + API-shape rationale.
    $requestable = Consumable::factory()->create(['requestable' => true]);
    $nonRequestable = Consumable::factory()->create(['requestable' => false]);

    $this->actingAs(User::factory()->create())
        ->get(route('account.requestable'))
        ->assertOk()
        ->assertViewHas('counts', fn ($counts) => ($counts['consumables'] ?? 0) > 0);

    $rows = $this->actingAsForApi(User::factory()->viewRequestableAssets()->create())
        ->getJson(route('api.consumables.requestable'))
        ->assertOk()
        ->json('rows');

    $ids = collect($rows)->pluck('id')->all();
    expect($ids)->toContain($requestable->id);
    expect($ids)->not->toContain($nonRequestable->id);
});

test('user can request a requestable consumable', function () {
    $consumable = Consumable::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'consumable',
            'itemId' => $consumable->id,
        ]), ['request-quantity' => 2])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $consumable->id)
        ->where('requestable_type', Consumable::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull();
    expect($request->quantity)->toEqual(2);
    expect($request->canceled_at)->toBeNull();
});

test('user cannot request a consumable that is not requestable', function () {
    $consumable = Consumable::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'consumable',
            'itemId' => $consumable->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $consumable->id)
        ->where('requestable_type', Consumable::class)
        ->first())->toBeNull();
});

test('user can cancel their own consumable request', function () {
    $consumable = Consumable::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $consumable->id,
        'requestable_type' => Consumable::class,
        'user_id' => $user->id,
    ]);

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'consumable',
            'itemId' => $consumable->id,
        ]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $consumable->id)
        ->where('requestable_type', Consumable::class)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('fmcs prevents cross company consumable request', function () {
    // A user in company A must not be able to request a consumable
    // that belongs to company B. The requestable-flag gate loads
    // through Consumable::Requestable which respects
    // the CompanyableTrait global scope, so the item never
    // resolves for the cross-company caller and the request is
    // refused with the standard "not requestable" error.
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $userInA = $companyA->users()->save(User::factory()->make());
    $consumableInB = Consumable::factory()->for($companyB)->create(['requestable' => true]);

    $this->actingAs($userInA)
        ->post(route('account/request-item', [
            'itemType' => 'consumable',
            'itemId' => $consumableInB->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $consumableInB->id)
        ->where('requestable_type', Consumable::class)
        ->first())->toBeNull('Cross-company user must not be able to create a request against a company they cannot see.');
});

test('api endpoint creates a consumable request', function () {
    $consumable = Consumable::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->postJson(route('api.consumables.requests.store', ['consumable' => $consumable->id]))
        ->assertOk()
        ->assertJson(['status' => 'success']);

    expect(CheckoutRequest::where('requestable_id', $consumable->id)
        ->where('requestable_type', Consumable::class)
        ->where('user_id', $user->id)
        ->whereNull('canceled_at')
        ->first())->not->toBeNull();
});

test('api cancel endpoint cancels the users own request', function () {
    $consumable = Consumable::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $consumable->id,
        'requestable_type' => Consumable::class,
        'user_id' => $user->id,
    ]);

    $this->actingAsForApi($user)
        ->postJson(route('api.consumables.requests.destroy', ['consumable' => $consumable->id]))
        ->assertOk()
        ->assertJson(['status' => 'success']);

    expect(CheckoutRequest::where('requestable_id', $consumable->id)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('api endpoint rejects a non requestable consumable', function () {
    $consumable = Consumable::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->postJson(route('api.consumables.requests.store', ['consumable' => $consumable->id]))
        ->assertStatus(403);

    expect(CheckoutRequest::where('requestable_id', $consumable->id)
        ->where('requestable_type', Consumable::class)
        ->first())->toBeNull();
});

test('api endpoint rejects a duplicate consumable request', function () {
    $consumable = Consumable::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $consumable->id,
        'requestable_type' => Consumable::class,
        'user_id' => $user->id,
    ]);

    $this->actingAsForApi($user)
        ->postJson(route('api.consumables.requests.store', ['consumable' => $consumable->id]))
        ->assertStatus(409);
});
