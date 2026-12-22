<?php

namespace Tests\Feature\Authentication;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;

/**
 * Regression coverage for the password_reset email-collation bypass:
 * Laravel's DatabaseTokenRepository runs `WHERE email = ?` on the
 * `password_resets` table. On MySQL/MariaDB with the default
 * `utf8mb4_unicode_ci` collation, that match is both case- AND
 * accent-insensitive, so `it-admin@acme-lab.test` and
 * `it-admin@acmé-lab.test` were treated as the same lookup key even
 * though they are two different mailboxes. Combined with no
 * user-id column on `password_resets`, that let a low-priv actor who
 * controlled a look-alike mailbox plant a legitimate reset row
 * (minted for the account THEY owned) that the broker would then
 * accept for a higher-priv user when the token was submitted against
 * `username=<victim>` on `/password/reset`.
 *
 * The app-layer fix overrides DatabaseTokenRepository with
 * BinaryEmailTokenRepository, which walks every collation-matched
 * row the WHERE returns and only accepts a row whose stored email
 * is byte-identical (hash_equals) to the submitting user's email.
 * These cases pin that behavior at the broker API level, independent
 * of the DB driver.
 */
beforeEach(function () {
    // ResetPasswordController registers 'throttle:10,1' in its ctor
    // and the array cache driver keeps counters alive across tests.
    Cache::flush();
});

test('look-alike email cannot redeem a token minted for another account', function () {
    // Two legitimately-registered accounts whose emails differ only by
    // an accent on the domain. Under the vulnerable WHERE this pair
    // collates equal. Under the fixed repository they do not.
    $victim = User::factory()->create([
        'email' => 'ops-admin@acme-lab.test',
        'activated' => 1,
    ]);
    $attacker = User::factory()->create([
        'username' => 'lookalike',
        'email' => 'ops-admin@acmé-lab.test',
        'activated' => 1,
    ]);

    $broker = Password::broker('users');
    $plaintextToken = $broker->createToken($attacker);

    // Confirm the broker wrote the attacker's row.
    expect(DB::table('password_resets')->where('email', $attacker->email)->count())
        ->toBeGreaterThanOrEqual(1);

    // Attack step: submit the attacker's token against the victim's
    // username. On the vulnerable broker the WHERE picks the
    // attacker's row, Hash::check passes, resetPassword rewrites the
    // victim's password. On the fixed broker the attacker's row is
    // skipped by hash_equals on email and the broker returns
    // INVALID_TOKEN.
    $originalHash = $victim->password;

    $result = $broker->reset(
        [
            'username' => $victim->username,
            'password' => 'MARKER-should-never-apply-9Qz!',
            'password_confirmation' => 'MARKER-should-never-apply-9Qz!',
            'token' => $plaintextToken,
            'email' => $victim->email,
        ],
        function ($user, $password) {
            $user->password = Hash::make($password);
            $user->save();
        }
    );

    expect($result)->toBe(Password::INVALID_TOKEN);

    $victim->refresh();
    expect($victim->password)->toBe($originalHash);
    expect(Hash::check('MARKER-should-never-apply-9Qz!', $victim->password))->toBeFalse();
});

test('case-folded look-alike email cannot redeem across accounts either', function () {
    $victim = User::factory()->create([
        'email' => 'UpperCase@example.test',
        'activated' => 1,
    ]);
    $attacker = User::factory()->create([
        'username' => 'casefold',
        'email' => 'uppercase@example.test',
        'activated' => 1,
    ]);

    $broker = Password::broker('users');
    $plaintextToken = $broker->createToken($attacker);

    $originalHash = $victim->password;

    $result = $broker->reset(
        [
            'username' => $victim->username,
            'password' => 'MARKER-casefold-9Qz!',
            'password_confirmation' => 'MARKER-casefold-9Qz!',
            'token' => $plaintextToken,
            'email' => $victim->email,
        ],
        function ($user, $password) {
            $user->password = Hash::make($password);
            $user->save();
        }
    );

    expect($result)->toBe(Password::INVALID_TOKEN);

    $victim->refresh();
    expect($victim->password)->toBe($originalHash);
});

test('a user can still redeem their own legitimately-minted reset token', function () {
    $user = User::factory()->create([
        'email' => 'legit@example.test',
        'activated' => 1,
    ]);

    $broker = Password::broker('users');
    $plaintextToken = $broker->createToken($user);

    $result = $broker->reset(
        [
            'username' => $user->username,
            'password' => 'brand-new-password-9Qz!',
            'password_confirmation' => 'brand-new-password-9Qz!',
            'token' => $plaintextToken,
            'email' => $user->email,
        ],
        function ($user, $password) {
            $user->password = Hash::make($password);
            $user->save();
        }
    );

    expect($result)->toBe(Password::PASSWORD_RESET);

    $user->refresh();
    expect(Hash::check('brand-new-password-9Qz!', $user->password))->toBeTrue();
});

test('invites broker also uses the binary-email repository', function () {
    // The welcome / invites flow uses `Password::broker('invites')`.
    // Both brokers share the password_resets table and the fix must
    // cover both. Seat the same attack against the invites broker.
    $victim = User::factory()->create([
        'email' => 'invited-admin@acme-lab.test',
        'activated' => 1,
    ]);
    $attacker = User::factory()->create([
        'username' => 'invite-lookalike',
        'email' => 'invited-admin@acmé-lab.test',
        'activated' => 1,
    ]);

    $broker = Password::broker('invites');
    $plaintextToken = $broker->createToken($attacker);

    $originalHash = $victim->password;

    $result = $broker->reset(
        [
            'username' => $victim->username,
            'password' => 'MARKER-invite-9Qz!',
            'password_confirmation' => 'MARKER-invite-9Qz!',
            'token' => $plaintextToken,
            'email' => $victim->email,
        ],
        function ($user, $password) {
            $user->password = Hash::make($password);
            $user->save();
        }
    );

    expect($result)->toBe(Password::INVALID_TOKEN);

    $victim->refresh();
    expect($victim->password)->toBe($originalHash);
});

test('end-to-end: POST /password/reset refuses a look-alike token against the victim username', function () {
    $victim = User::factory()->create([
        'email' => 'e2e-admin@acme-lab.test',
        'activated' => 1,
    ]);
    $attacker = User::factory()->create([
        'username' => 'e2e-lookalike',
        'email' => 'e2e-admin@acmé-lab.test',
        'activated' => 1,
    ]);

    $plaintextToken = Password::broker('users')->createToken($attacker);
    $originalHash = $victim->password;

    $this->post('/password/reset', [
        'token' => $plaintextToken,
        'username' => $victim->username,
        'password' => 'MARKER-e2e-9Qz!',
        'password_confirmation' => 'MARKER-e2e-9Qz!',
        '_token' => csrf_token(),
    ]);

    $victim->refresh();
    expect($victim->password)->toBe($originalHash);
    expect(Hash::check('MARKER-e2e-9Qz!', $victim->password))->toBeFalse();
});

test('BinaryEmailTokenRepository is actually bound by the manager', function () {
    // Sanity check that the AuthServiceProvider binding of
    // SnipePasswordBrokerManager succeeded. Introspection beats
    // trusting the service provider by eye.
    $manager = app('auth.password');
    expect($manager)->toBeInstanceOf(\App\Auth\SnipePasswordBrokerManager::class);

    $broker = $manager->broker('users');
    $reflection = new \ReflectionObject($broker);
    $tokens = $reflection->getProperty('tokens');
    $tokens->setAccessible(true);
    expect($tokens->getValue($broker))->toBeInstanceOf(\App\Auth\BinaryEmailTokenRepository::class);
});
