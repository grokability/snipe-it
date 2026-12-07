<?php

use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\User;
use Illuminate\Notifications\ChannelManager;
use Illuminate\Support\Facades\Log;

test('user can cancel their own pending request', function () {
    $asset = Asset::factory()->create();
    $user = User::factory()->create();
    CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $user->id]);

    $this->actingAs($user)
        ->post(route('account/request-item', ['itemType' => 'asset', 'itemId' => $asset->id]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $asset->id)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('non admin cannot cancel another users request via requestinguser param', function () {
    // Admin-cancel is inferred from a requestingUser param that
    // differs from the auth id. Non-admin callers who hand-craft
    // that URL get rejected server-side.
    $asset = Asset::factory()->create();
    $victim = User::factory()->create();
    CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $victim->id]);

    $this->actingAs(User::factory()->create())
        ->post(route('account/request-item', [
            'itemType' => 'asset',
            'itemId' => $asset->id,
            'requestingUser' => $victim->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect(CheckoutRequest::where('requestable_id', $asset->id)
        ->where('user_id', $victim->id)
        ->whereNotNull('canceled_at')
        ->first())->toBeNull();
});

test('non admin with own pending request is blocked when trying admin cancel url', function () {
    // Actor has their own open request AND passes a different
    // requestingUser id (the victim's). Since actor isn't
    // admin, the whole request is rejected - neither their own
    // nor the victim's request is canceled. This is the
    // security-friendlier behavior compared to the old shape
    // (which silently self-canceled and ignored the URL noise).
    $asset = Asset::factory()->create();
    $actor = User::factory()->create();
    $victim = User::factory()->create();

    $actorRequest = CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $actor->id]);
    $victimRequest = CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $victim->id]);

    $this->actingAs($actor)
        ->post(route('account/request-item', [
            'itemType' => 'asset',
            'itemId' => $asset->id,
            'requestingUser' => $victim->id,
        ]))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($actorRequest->fresh()->canceled_at)->toBeNull();
    expect($victimRequest->fresh()->canceled_at)->toBeNull();
});

test('superuser can cancel another users request', function () {
    $asset = Asset::factory()->create();
    $victim = User::factory()->create();
    CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $victim->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('account/request-item', [
            'itemType' => 'asset',
            'itemId' => $asset->id,
            'requestingUser' => $victim->id,
        ]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $asset->id)
        ->where('user_id', $victim->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});

test('cancel succeeds and logs warning when notification throws', function () {
    $asset = Asset::factory()->create();
    $user = User::factory()->create();
    CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $user->id]);

    $this->settings->enableAlertEmail();
    config(['app.lock_passwords' => false]);

    $this->mock(ChannelManager::class, function ($mock) {
        $mock->shouldReceive('send')->andThrow(new \Exception('Mail server down'));
    });

    Log::spy();

    $this->actingAs($user)
        ->post(route('account/request-item', ['itemType' => 'asset', 'itemId' => $asset->id]))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(CheckoutRequest::where('requestable_id', $asset->id)
        ->where('user_id', $user->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();

    Log::shouldHaveReceived('warning')->once();
});

test('new request succeeds and logs warning when notification throws', function () {
    $asset = Asset::factory()->requestable()->create();
    $user = User::factory()->create();

    $this->settings->enableAlertEmail();
    config(['app.lock_passwords' => false]);

    $this->mock(ChannelManager::class, function ($mock) {
        $mock->shouldReceive('send')->andThrow(new \Exception('Mail server down'));
    });

    Log::spy();

    $this->actingAs($user)
        ->post(route('account/request-item', ['itemType' => 'asset', 'itemId' => $asset->id]))
        ->assertRedirect()
        ->assertSessionHas('success');

    expect(CheckoutRequest::where('requestable_id', $asset->id)
        ->where('user_id', $user->id)
        ->whereNull('canceled_at')
        ->first())->not->toBeNull();

    Log::shouldHaveReceived('warning')->once();
});

test('admin can cancel another users request', function () {
    $asset = Asset::factory()->create();
    $victim = User::factory()->create();
    CheckoutRequest::factory()->create(['requestable_id' => $asset->id, 'requestable_type' => Asset::class, 'user_id' => $victim->id]);

    $this->actingAs(User::factory()->admin()->create())
        ->post(route('account/request-item', [
            'itemType' => 'asset',
            'itemId' => $asset->id,
            'requestingUser' => $victim->id,
        ]))
        ->assertRedirect();

    expect(CheckoutRequest::where('requestable_id', $asset->id)
        ->where('user_id', $victim->id)
        ->whereNotNull('canceled_at')
        ->first())->not->toBeNull();
});
