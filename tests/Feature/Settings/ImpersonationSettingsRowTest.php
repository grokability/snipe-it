<?php

use App\Models\User;

test('row shows disabled state when no usernames configured', function () {
    config(['app.user_impersonation_usernames' => []]);

    $admin = User::factory()->superuser()->create();

    $this->actingAs($admin)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee(trans('admin/settings/general.user_impersonation'))
        ->assertSee(trans('admin/settings/general.user_impersonation_disabled'));
});

test('row lists a valid superuser without warnings', function () {
    $allowed = User::factory()->superuser()->create(['username' => 'allowed_super']);
    config(['app.user_impersonation_usernames' => [$allowed->username]]);

    $admin = User::factory()->superuser()->create();

    $this->actingAs($admin)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee($allowed->display_name)
        ->assertSee($allowed->username)
        ->assertDontSee(trans('admin/settings/general.user_impersonation_not_superuser'))
        ->assertDontSee(trans('admin/settings/general.user_impersonation_missing'));
});

test('row flags non superuser in allowlist', function () {
    $notSuper = User::factory()->admin()->create(['username' => 'not_super']);
    config(['app.user_impersonation_usernames' => [$notSuper->username]]);

    $admin = User::factory()->superuser()->create();

    $this->actingAs($admin)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee($notSuper->display_name)
        ->assertSee(trans('admin/settings/general.user_impersonation_not_superuser'));
});

test('row flags missing username', function () {
    config(['app.user_impersonation_usernames' => ['ghost_admin']]);

    $admin = User::factory()->superuser()->create();

    $this->actingAs($admin)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee('ghost_admin')
        ->assertSee(trans('admin/settings/general.user_impersonation_missing'));
});

test('row case insensitively matches usernames', function () {
    $allowed = User::factory()->superuser()->create(['username' => 'SnipeAdmin']);
    config(['app.user_impersonation_usernames' => ['snipeadmin']]);

    $admin = User::factory()->superuser()->create();

    $this->actingAs($admin)
        ->get(route('settings.index'))
        ->assertOk()
        ->assertSee($allowed->display_name)
        ->assertDontSee(trans('admin/settings/general.user_impersonation_missing'));
});
