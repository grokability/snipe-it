<?php

use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\License;
use App\Models\User;

/**
 * License gained the Requestable trait + per-row `requestable`
 * boolean alongside Consumable / Component / Accessory. Coverage
 * matches ConsumableRequestTest / ComponentRequestTest to keep the
 * behavior symmetric across every requestable type.
 */
test('requestable index lists requestable licenses', function () {
    // API-backed. See AccessoryRequestTest for the rationale.
    $requestable = License::factory()->create(['requestable' => true]);
    $nonRequestable = License::factory()->create(['requestable' => false]);

    $this->actingAs(User::factory()->create())
        ->get(route('account.requestable'))
        ->assertOk()
        ->assertViewHas('counts', fn ($counts) => ($counts['licenses'] ?? 0) > 0);

    $rows = $this->actingAsForApi(User::factory()->viewRequestableAssets()->create())
        ->getJson(route('api.licenses.requestable'))
        ->assertOk()
        ->json('rows');

    $ids = collect($rows)->pluck('id')->all();
    expect($ids)->toContain($requestable->id);
    expect($ids)->not->toContain($nonRequestable->id);
});

test('user can request a requestable license', function () {
    $license = License::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'license',
            'itemId' => $license->id,
        ]), ['request-quantity' => 1])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $license->id)
        ->where('requestable_type', License::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull();
    expect($request->canceled_at)->toBeNull();
});

test('user cannot request a license that is not requestable', function () {
    $license = License::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'license',
            'itemId' => $license->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $license->id)
        ->where('requestable_type', License::class)
        ->first())->toBeNull();
});

test('user can cancel their own license request', function () {
    $license = License::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $license->id,
        'requestable_type' => License::class,
        'user_id' => $user->id,
    ]);

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'license',
            'itemId' => $license->id,
        ]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $license->id)
        ->where('requestable_type', License::class)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('fmcs prevents cross company license request', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $userInA = $companyA->users()->save(User::factory()->make());
    $licenseInB = License::factory()->for($companyB)->create(['requestable' => true]);

    $this->actingAs($userInA)
        ->post(route('account/request-item', [
            'itemType' => 'license',
            'itemId' => $licenseInB->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $licenseInB->id)
        ->where('requestable_type', License::class)
        ->first())->toBeNull('Cross-company user must not be able to create a request against a license they cannot see.');
});

test('api endpoint creates a license request', function () {
    $license = License::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->postJson(route('api.licenses.requests.store', ['license' => $license->id]))
        ->assertOk()
        ->assertJson(['status' => 'success']);

    expect(CheckoutRequest::where('requestable_id', $license->id)
        ->where('requestable_type', License::class)
        ->where('user_id', $user->id)
        ->whereNull('canceled_at')
        ->first())->not->toBeNull();
});

test('api cancel endpoint cancels the users own license request', function () {
    $license = License::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $license->id,
        'requestable_type' => License::class,
        'user_id' => $user->id,
    ]);

    $this->actingAsForApi($user)
        ->postJson(route('api.licenses.requests.destroy', ['license' => $license->id]))
        ->assertOk()
        ->assertJson(['status' => 'success']);

    expect(CheckoutRequest::where('requestable_id', $license->id)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('api endpoint rejects a non requestable license', function () {
    $license = License::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->postJson(route('api.licenses.requests.store', ['license' => $license->id]))
        ->assertStatus(403);

    expect(CheckoutRequest::where('requestable_id', $license->id)
        ->where('requestable_type', License::class)
        ->first())->toBeNull();
});

test('api endpoint rejects a duplicate license request', function () {
    $license = License::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $license->id,
        'requestable_type' => License::class,
        'user_id' => $user->id,
    ]);

    $this->actingAsForApi($user)
        ->postJson(route('api.licenses.requests.store', ['license' => $license->id]))
        ->assertStatus(409);
});
