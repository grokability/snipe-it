<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\User;

/**
 * Coverage for the "my open requests" surfaces at /account/requested
 * (the shell page) and GET /api/v1/account/requests (the data source
 * the shell page hydrates from). Adds self-cancel wiring: each row
 * carries a cancel_url and POSTing to it from the request owner
 * cancels the row without needing an admin gate.
 */
test('api row scopes to the authed user and open requests only', function () {
    $user = User::factory()->create();
    $other = User::factory()->create();
    $asset = Asset::factory()->requestable()->create();
    $accessory = Accessory::factory()->create(['requestable' => true]);

    $openOwn = CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);
    CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $accessory->id,
        'requestable_type' => Accessory::class,
        'canceled_at' => now(),
    ]);
    CheckoutRequest::factory()->create([
        'user_id' => $other->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);

    $response = $this->actingAsForApi($user)
        ->getJson(route('api.assets.requested'))
        ->assertOk();

    $rows = $response->json('rows') ?? [];
    expect($rows)->toHaveCount(1, 'Only the auth user\'s single open request should surface.');
    expect($rows[0]['id'])->toBe($openOwn->id);
    expect($rows[0])->toHaveKey('cancel_url');
    $this->assertStringContainsString('/account/request/asset/'.$asset->id, $rows[0]['cancel_url']);
});

test('posting to the cancel url cancels the users own request', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->requestable()->create();
    $request = CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);

    $this->actingAs($user)
        ->post(route('account/request-item', [
            'itemType' => 'asset',
            'itemId' => $asset->id,
        ]))
        ->assertRedirect();

    expect($request->fresh()->canceled_at)->not->toBeNull('Self-POST from the row owner must flip canceled_at.');
});

test('shell page loads for authed user', function () {
    // The page is API-backed so this only pins the route + view
    // wire-up. The self-cancel column contents themselves render
    // client-side via userRequestCancelFormatter (JS), which is
    // outside the test scope.
    $this->actingAs(User::factory()->create())
        ->get(route('account.requested'))
        ->assertOk();
});
