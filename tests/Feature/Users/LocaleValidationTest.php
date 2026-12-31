<?php

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Regression coverage for GHSA-32qc-mqpw-c2g3. Before the fix, the
 * `locale` column on `users` and `settings` was validated only for
 * length (`max:10|nullable`). A user with `users.view` and `users.edit`
 * could PATCH another user's locale to `en-US/` or similar, after
 * which Laravel's Translator threw `Invalid characters present in
 * locale` on every subsequent request from the victim's session.
 * BulkUsersController let one request poison every superuser and
 * admin at once.
 *
 * Fix: `supported_locale` Validator rule gates both User::$rules and
 * Setting::$rules against the `localizations.languages` whitelist.
 * CheckLocale middleware + User::preferredLocale() defensively fall
 * back to the app-default locale on any value containing /, \, ..,
 * \0 so already-poisoned installs recover.
 */
test('user validation rejects path-traversal locale', function () {
    $user = User::factory()->create();
    $user->locale = 'en-US/';

    expect($user->save())->toBeFalse();
    expect($user->getErrors()->has('locale'))->toBeTrue();
});

test('user validation rejects dot-dot locale', function () {
    $user = User::factory()->create();
    $user->locale = '../../..';

    expect($user->save())->toBeFalse();
    expect($user->getErrors()->has('locale'))->toBeTrue();
});

test('user validation rejects backslash locale', function () {
    $user = User::factory()->create();
    $user->locale = 'aaaa\\';

    expect($user->save())->toBeFalse();
    expect($user->getErrors()->has('locale'))->toBeTrue();
});

test('user validation rejects null-byte locale', function () {
    $user = User::factory()->create();
    $user->locale = "en\0US";

    expect($user->save())->toBeFalse();
    expect($user->getErrors()->has('locale'))->toBeTrue();
});

test('user validation rejects unknown code even without special characters', function () {
    $user = User::factory()->create();
    $user->locale = 'xx-XX';

    expect($user->save())->toBeFalse();
    expect($user->getErrors()->has('locale'))->toBeTrue();
});

test('user validation accepts a supported locale from the picker list', function () {
    $user = User::factory()->create();
    $user->locale = 'de-DE';

    expect($user->save())->toBeTrue();
});

test('user validation accepts null locale', function () {
    $user = User::factory()->create();
    $user->locale = null;

    expect($user->save())->toBeTrue();
});

test('setting validation rejects path-traversal locale', function () {
    $setting = Setting::getSettings();
    $setting->locale = 'en-US/';

    expect($setting->save())->toBeFalse();
    expect($setting->getErrors()->has('locale'))->toBeTrue();
});

test('CheckLocale middleware recovers from a poisoned stored user locale', function () {
    // Already-exploited install: the stored value bypasses validation
    // via direct DB update (mimics a row written on the vulnerable
    // version). CheckLocale must detect it on read and fall back so
    // the victim's session is usable again.
    $victim = User::factory()->create();
    DB::table('users')->where('id', $victim->id)->update(['locale' => 'en-US/']);

    $response = $this->actingAs($victim->fresh())->get('/');

    // Vulnerable code 500s on every request with the poisoned locale.
    // The fix routes to a normal 2xx or 3xx redirect instead.
    expect($response->status())->toBeLessThan(500);
    expect(app()->getLocale())->toBe(config('app.locale'));
});

test('preferredLocale falls back on a poisoned stored value', function () {
    $victim = User::factory()->create();
    DB::table('users')->where('id', $victim->id)->update(['locale' => 'en-US/']);

    expect($victim->fresh()->preferredLocale())->toBe(config('app.locale'));
});

test('bulk edit cannot poison a superuser locale', function () {
    $actor = User::factory()->editUsers()->viewUsers()->create();
    $superuser = User::factory()->superuser()->create();

    $this->actingAs($actor)
        ->post(route('users/bulksave'), [
            'ids' => [$superuser->id],
            'locale' => 'en-US/',
        ]);

    expect($superuser->fresh()->locale)->not->toBe('en-US/');
});
