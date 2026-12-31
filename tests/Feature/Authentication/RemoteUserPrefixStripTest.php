<?php

use App\Models\Setting;
use App\Models\User;

/**
 * Regression coverage for the REMOTE_USER prefix-takeover fix.
 */
beforeEach(function () {
    User::factory()->superuser()->create(['username' => 'admin', 'activated' => 1]);
    Setting::getSettings()->forceFill(['login_remote_user_enabled' => 1])->saveQuietly();
});

test('backslash crafted username does not strip to a real user', function () {
    $this->withServerVariables(['REMOTE_USER' => 'x\\admin'])->get('/login');

    $this->assertGuest();
});

test('google iap prefix anywhere other than the start does not strip', function () {
    $this->withServerVariables(['REMOTE_USER' => 'mallory accounts.google.com:admin'])->get('/login');

    $this->assertGuest();
});

test('bare mismatched username does not log in', function () {
    $this->withServerVariables(['REMOTE_USER' => 'mallory'])->get('/login');

    $this->assertGuest();
});

test('google iap prefix at the start still strips and logs in', function () {
    $this->withServerVariables(['REMOTE_USER' => 'accounts.google.com:admin'])->get('/login');

    expect(auth()->check())->toBeTrue();
    expect(auth()->user()->username)->toBe('admin');
});

test('plain username matching an active account logs in', function () {
    $this->withServerVariables(['REMOTE_USER' => 'admin'])->get('/login');

    expect(auth()->check())->toBeTrue();
    expect(auth()->user()->username)->toBe('admin');
});

test('domain backslash username does not log in', function () {
    // Pre-fix this stripped to `admin` and logged in as the superuser.
    // Post-fix the raw value is looked up as `CORP\admin`, which is not
    // a stored username, so the login is rejected. IIS admins who need
    // this working strip in the webserver layer now.
    $this->withServerVariables(['REMOTE_USER' => 'CORP\\admin'])->get('/login');

    $this->assertGuest();
});
