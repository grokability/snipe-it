<?php

use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\Component;
use App\Models\User;

test('requestable index lists requestable components', function () {
    // API-backed. See AccessoryRequestTest for the rationale.
    $requestable = Component::factory()->create(['requestable' => true]);
    $nonRequestable = Component::factory()->create(['requestable' => false]);

    $this->actingAs(User::factory()->create())
        ->get(route('account.requestable'))
        ->assertOk()
        ->assertViewHas('counts', fn ($counts) => ($counts['components'] ?? 0) > 0);

    $rows = $this->actingAsForApi(User::factory()->viewRequestableAssets()->create())
        ->getJson(route('api.components.requestable'))
        ->assertOk()
        ->json('rows');

    $ids = collect($rows)->pluck('id')->all();
    expect($ids)->toContain($requestable->id);
    expect($ids)->not->toContain($nonRequestable->id);
});

test('user can request a requestable component', function () {
    $component = Component::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'component',
            'itemId' => $component->id,
        ]), ['request-quantity' => 4])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $component->id)
        ->where('requestable_type', Component::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull();
    expect($request->quantity)->toEqual(4);
    expect($request->canceled_at)->toBeNull();
});

test('user cannot request a component that is not requestable', function () {
    $component = Component::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'component',
            'itemId' => $component->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $component->id)
        ->where('requestable_type', Component::class)
        ->first())->toBeNull();
});

test('user can cancel their own component request', function () {
    $component = Component::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $component->id,
        'requestable_type' => Component::class,
        'user_id' => $user->id,
    ]);

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'component',
            'itemId' => $component->id,
        ]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $component->id)
        ->where('requestable_type', Component::class)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('fmcs prevents cross company component request', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $userInA = $companyA->users()->save(User::factory()->make());
    $componentInB = Component::factory()->for($companyB)->create(['requestable' => true]);

    $this->actingAs($userInA)
        ->post(route('account/request-item', [
            'itemType' => 'component',
            'itemId' => $componentInB->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $componentInB->id)
        ->where('requestable_type', Component::class)
        ->first())->toBeNull('Cross-company user must not be able to create a request against a company they cannot see.');
});

test('api endpoint creates a component request', function () {
    $component = Component::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->postJson(route('api.components.requests.store', ['component' => $component->id]))
        ->assertOk()
        ->assertJson(['status' => 'success']);

    expect(CheckoutRequest::where('requestable_id', $component->id)
        ->where('requestable_type', Component::class)
        ->where('user_id', $user->id)
        ->whereNull('canceled_at')
        ->first())->not->toBeNull();
});

test('api cancel endpoint cancels the users own request', function () {
    $component = Component::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $component->id,
        'requestable_type' => Component::class,
        'user_id' => $user->id,
    ]);

    $this->actingAsForApi($user)
        ->postJson(route('api.components.requests.destroy', ['component' => $component->id]))
        ->assertOk()
        ->assertJson(['status' => 'success']);

    expect(CheckoutRequest::where('requestable_id', $component->id)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('api endpoint rejects a non requestable component', function () {
    $component = Component::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->postJson(route('api.components.requests.store', ['component' => $component->id]))
        ->assertStatus(403);

    expect(CheckoutRequest::where('requestable_id', $component->id)
        ->where('requestable_type', Component::class)
        ->first())->toBeNull();
});

test('api endpoint rejects a duplicate component request', function () {
    $component = Component::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $component->id,
        'requestable_type' => Component::class,
        'user_id' => $user->id,
    ]);

    $this->actingAsForApi($user)
        ->postJson(route('api.components.requests.store', ['component' => $component->id]))
        ->assertStatus(409);
});
