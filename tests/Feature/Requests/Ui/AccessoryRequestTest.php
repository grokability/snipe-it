<?php

use App\Models\Accessory;
use App\Models\CheckoutRequest;
use App\Models\User;

test('requestable index lists requestable accessories', function () {
    // The accessories tab on /account/requestable is now
    // API-backed via api.accessories.requestable. Shell page still
    // needs a non-empty $accessories view var so the tab-badge
    // count renders (0 hides the tab entirely), and the API row
    // shape has to include the requestable one + omit the
    // non-requestable one.
    $requestableAccessory = Accessory::factory()->create(['requestable' => true]);
    $nonRequestable = Accessory::factory()->create(['requestable' => false]);

    $this->actingAs(User::factory()->create())
        ->get(route('account.requestable'))
        ->assertOk()
        ->assertViewHas('counts', fn ($counts) => ($counts['accessories'] ?? 0) > 0);

    $rows = $this->actingAsForApi(User::factory()->viewRequestableAssets()->create())
        ->getJson(route('api.accessories.requestable'))
        ->assertOk()
        ->json('rows');

    $ids = collect($rows)->pluck('id')->all();
    expect($ids)->toContain($requestableAccessory->id);
    expect($ids)->not->toContain($nonRequestable->id);
});

test('user can request a requestable accessory', function () {
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]), ['request-quantity' => 3])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull('A checkout request should have been created for the accessory.');
    expect($request->quantity)->toEqual(3, 'The requested quantity should be persisted.');
    expect($request->canceled_at)->toBeNull();
});

test('user cannot request an accessory that is not requestable', function () {
    $accessory = Accessory::factory()->create(['requestable' => false]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->first())->toBeNull();
});

test('user can cancel their own accessory request', function () {
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $user = User::factory()->create();
    CheckoutRequest::factory()->create([
        'requestable_id' => $accessory->id,
        'requestable_type' => Accessory::class,
        'user_id' => $user->id,
    ]);

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('user can request an accessory with a reservation window', function () {
    // Reservation dates are optional (persist the "start blank ->
    // no window" story), but when supplied both should land on the
    // CheckoutRequest row so the future calendar-events pipeline
    // has something to hydrate from.
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]), [
            'request-quantity' => 2,
            'start_date' => '2026-09-01',
            'end_date' => '2026-09-05',
        ])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull();
    expect($request->start_date->toDateString())->toBe('2026-09-01');
    expect($request->end_date->toDateString())->toBe('2026-09-05');
});

test('user can attach notes to an accessory request', function () {
    // Notes are optional but persist end-to-end when supplied: on
    // the row for admin-queue rendering and via the notification
    // for the fulfillment email/slack.
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]), [
            'request-quantity' => 1,
            'notes' => 'Needed for the Q3 offsite',
        ])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull();
    expect($request->notes)->toBe('Needed for the Q3 offsite');
});

test('blank notes do not persist as empty string', function () {
    // An untouched textarea shouldn't create an empty "Additional
    // Notes" block in the admin's email. Controller coerces the
    // empty string to null.
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]), [
            'request-quantity' => 1,
            'notes' => '',
        ])
        ->assertRedirect();

    $request = CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->where('user_id', $user->id)
        ->first();

    expect($request)->not->toBeNull();
    expect($request->notes)->toBeNull();
});

test('request is rejected when end date precedes start date', function () {
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'accessory',
            'itemId' => $accessory->id,
        ]), [
            'request-quantity' => 1,
            'start_date' => '2026-09-10',
            'end_date' => '2026-09-05',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('end_date');

    expect(CheckoutRequest::where('requestable_id', $accessory->id)
        ->where('requestable_type', Accessory::class)
        ->first())->toBeNull('A request with an inverted date range must not persist.');
});

test('admin requested api endpoint includes accessory requests', function () {
    // The admin "Requested" queue is a polymorphic list of all
    // checkout requests. It renders from GET /api/v1/requests
    // (the /hardware/requested Blade page is now a shell that
    // hydrates from the same endpoint), so this test asserts on
    // the API row rather than the server-rendered HTML.
    $accessory = Accessory::factory()->create(['requestable' => true]);
    $request = CheckoutRequest::factory()->create([
        'requestable_id' => $accessory->id,
        'requestable_type' => Accessory::class,
        'user_id' => User::factory()->create()->id,
    ]);

    $rows = $this->actingAsForApi(User::factory()->checkoutAccessories()->create())
        ->getJson(route('api.requests.index'))
        ->assertOk()
        ->json('rows');

    $row = collect($rows)->firstWhere('id', $request->id);
    expect($row)->not->toBeNull();
    expect($row['requestable']['name'])->toBe($accessory->name);
    expect($row['requestable']['type'])->toBe('Accessory');
});
