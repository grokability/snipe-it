<?php

namespace Tests\Feature\Authentication;

use App\Http\Controllers\Auth\LoginController;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * GHSA-8686-554c-237m: the login lockout counted attempts per spelling
 * of the account name, because `ThrottlesLogins::throttleKey()` built
 * its cache key from `Str::transliterate(Str::lower($request->input))`
 * on the raw submitted username, while the DB user lookup used the
 * `utf8mb4_unicode_ci` collation which ignores a zero-width space
 * (U+200B) inside the name. `labadmin`, `l​abadmin`, `la​badmin`,
 * etc. all resolved to the same user row at auth time but each
 * produced a different throttle key, so the attacker got a fresh
 * N-attempt bucket per spelling and the per-account lockout never
 * actually held.
 *
 * laravel/ui 4.6.4 reshaped `throttleKey()` to look up the user
 * through the configured provider first and key by `user:<id>|<ip>`
 * when a user resolves. Any input that resolves to the same user row
 * (regardless of ZWSP padding, case, or other collation-folded
 * variants the MySQL `utf8mb4_unicode_ci` lookup ignores) produces
 * the same key and shares a single lockout bucket.
 *
 * The user-row equivalence of ZWSP spellings is a property of the
 * MySQL collation and is exercised by the MySQL CI matrix. These
 * tests pin the two branches of the new throttleKey shape so that
 * the equivalence actually translates to equal cache keys: resolved
 * user => `user:<id>|<ip>`, non-resolved input => fallback
 * transliterate key.
 */
beforeEach(function () {
    Setting::factory()->create();
});

function callThrottleKeyWith(string $username): string
{
    $controller = new class(app(\App\Services\Saml::class)) extends LoginController
    {
        public function callThrottleKey(Request $request): string
        {
            return $this->throttleKey($request);
        }
    };

    $request = Request::create('/login', 'POST', ['username' => $username]);
    $request->server->set('REMOTE_ADDR', '203.0.113.42');

    return $controller->callThrottleKey($request);
}

test('throttle key for a resolved user is keyed by user id, not by submitted spelling', function () {
    // The attack GHSA-8686 described hinged on the key being derived
    // from the raw input spelling. The fix changes the key shape to
    // `user:<id>|<ip>` so any input that resolves to the same user
    // row produces the same key. ZWSP padding variants of the same
    // username resolve to the same user through the MySQL
    // `utf8mb4_unicode_ci` lookup and inherit the same key for free.
    $user = User::factory()->create(['username' => 'labadmin']);

    $key = callThrottleKeyWith('labadmin');

    expect($key)->toBe('user:'.$user->id.'|203.0.113.42');
});

test('throttle key for a non-resolved username falls back to the transliterate key', function () {
    // Preserves the per-spelling behaviour for inputs that do not
    // resolve to a real user. Nothing can actually log in with a
    // made-up username, so the shared-bucket fix is scoped to the
    // resolving-user case.
    $key = callThrottleKeyWith('nobody-here');

    expect($key)->not->toContain('user:');
    expect($key)->toContain('nobody-here');
});

