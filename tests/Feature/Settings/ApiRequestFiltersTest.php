<?php

use App\Models\Setting;
use App\Models\User;

test('api settings page requires superuser', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.oauth.index'))
        ->assertForbidden();
});

test('api request filters tab renders for superuser', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('settings.oauth.index'))
        ->assertOk()
        ->assertSee('api-request-filters', false);
});

test('textarea is pre filled with defaults when setting is null', function () {
    // Ensure the column starts unset.
    Setting::getSettings()->forceFill(['blocked_api_user_agents' => null])->save();

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->get(route('settings.oauth.index'))
        ->assertOk();

    $response->assertSee('curl/', false);
    $response->assertSee('PostmanRuntime/', false);
});

test('post persists master toggle patterns and blank flag', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.oauth.request_filters.save'), [
            'block_api_user_agents' => '1',
            'blocked_api_user_agents' => "curl/\nfoo-client/",
            'block_blank_api_user_agents' => '1',
        ])
        ->assertRedirect();

    $fresh = Setting::getSettings()->fresh();
    expect($fresh->block_api_user_agents)->toBeTrue();
    expect($fresh->blocked_api_user_agents)->toBe("curl/\nfoo-client/");
    expect($fresh->block_blank_api_user_agents)->toBeTrue();
});

test('post without blank flag treats it as false', function () {
    Setting::getSettings()->forceFill(['block_blank_api_user_agents' => true])->save();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.oauth.request_filters.save'), [
            'block_api_user_agents' => '1',
            'blocked_api_user_agents' => 'curl/',
            // block_blank_api_user_agents intentionally absent — hidden=0 sentinel covers it
        ])
        ->assertRedirect();

    expect(Setting::getSettings()->fresh()->block_blank_api_user_agents)->toBeFalse();
});

test('post with empty textarea clears patterns to null', function () {
    Setting::getSettings()->forceFill(['blocked_api_user_agents' => 'curl/'])->save();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.oauth.request_filters.save'), [
            'block_api_user_agents' => '1',
            'blocked_api_user_agents' => '',
        ])
        ->assertRedirect();

    expect(Setting::getSettings()->fresh()->blocked_api_user_agents)->toBeNull();
});

test('post with unchecked master persists false and preserves textarea', function () {
    // Saving with the master unchecked should turn blocking off but keep the textarea
    // contents so the admin doesn't have to re-type the list to re-enable it later.
    Setting::getSettings()->forceFill([
        'block_api_user_agents' => true,
        'blocked_api_user_agents' => "curl/\nfoo-client/",
    ])->save();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.oauth.request_filters.save'), [
            'block_api_user_agents' => '0',
            'blocked_api_user_agents' => "curl/\nfoo-client/",
        ])
        ->assertRedirect();

    $fresh = Setting::getSettings()->fresh();
    expect($fresh->block_api_user_agents)->toBeFalse();
    expect($fresh->blocked_api_user_agents)->toBe("curl/\nfoo-client/");
});

test('post is blocked when app is in demo mode', function () {
    config(['app.lock_passwords' => true]);

    Setting::getSettings()->forceFill([
        'block_api_user_agents' => false,
        'blocked_api_user_agents' => null,
        'block_blank_api_user_agents' => false,
    ])->save();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.oauth.request_filters.save'), [
            'block_api_user_agents' => '1',
            'blocked_api_user_agents' => "curl/\nfoo-client/",
            'block_blank_api_user_agents' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHas('error');

    // Nothing should have changed.
    $fresh = Setting::getSettings()->fresh();
    expect($fresh->block_api_user_agents)->toBeFalse();
    expect($fresh->blocked_api_user_agents)->toBeNull();
    expect($fresh->block_blank_api_user_agents)->toBeFalse();
});

test('post without master flag treats it as false', function () {
    Setting::getSettings()->forceFill(['block_api_user_agents' => true])->save();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.oauth.request_filters.save'), [
            // block_api_user_agents intentionally absent — hidden=0 sentinel covers it
            'blocked_api_user_agents' => '',
        ])
        ->assertRedirect();

    expect(Setting::getSettings()->fresh()->block_api_user_agents)->toBeFalse();
});
