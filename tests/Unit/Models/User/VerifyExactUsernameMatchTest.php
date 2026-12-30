<?php

/**
 * Coverage for User::verifyExactUsernameMatch, the SSO/federated-auth ATO
 * guard against DB collation folding. The MySQL/MariaDB default collation
 * utf8mb4_unicode_ci treats snipeitreport3 and snípeitreport3 as equal, so
 * `WHERE username = ?` can return the wrong row for an attacker-controlled
 * external identifier. The helper re-checks the resolved user's username
 * against the caller-provided identifier every federated auth callsite
 * (SAML, LDAP, REMOTE_USER, Google OAuth) runs before trusting the row.
 * Comparison is case-insensitive (both sides lowercased) because most IdPs
 * treat usernames case-insensitively and locking admins out on case-only
 * mismatches was a real support burden. Everything else (accents, whitespace,
 * unicode lookalikes) is still rejected. These tests instantiate the User
 * model without touching the DB because the helper is a pure function on the
 * resolved row plus the expected string.
 *
 * Original vulnerability report: whale120 (@whale120_tw), DEVCORE Internship
 * Program.
 */

namespace Tests\Unit\Models\User;

use App\Models\User;

test('null user returns null', function () {
    expect(User::verifyExactUsernameMatch(null, 'anything'))->toBeNull();
});

test('null user returns null even when expected is empty', function () {
    expect(User::verifyExactUsernameMatch(null, ''))->toBeNull();
});

test('exact byte match returns the user', function () {
    $user = new User(['username' => 'snipeitreport3']);

    expect(User::verifyExactUsernameMatch($user, 'snipeitreport3'))->toBe($user);
});

/**
 * The literal customer-report scenario: MySQL's utf8mb4_unicode_ci returns
 * the snipeitreport3 row when the query is snípeitreport3 (accented i).
 * The helper must reject that row so SAML/LDAP/etc. cannot log in as it.
 */
test('accented variant is rejected', function () {
    $user = new User(['username' => 'snipeitreport3']);

    expect(User::verifyExactUsernameMatch($user, 'snípeitreport3'))->toBeNull();
});

/**
 * Deliberate compromise: most IdPs treat usernames case-insensitively,
 * and admins were locking themselves out when the case in their IdP
 * didn't match the case in their Snipe-IT user row. The helper now
 * lowercases both sides before comparing, so `Admin` and `ADMIN` from
 * a SAML/LDAP assertion resolve to the local `admin` row. Accent-,
 * whitespace-, and lookalike-character folding are still rejected
 * because those aren't handled by strtolower.
 */
test('case variant matches', function () {
    $user = new User(['username' => 'admin']);

    expect(User::verifyExactUsernameMatch($user, 'Admin'))->toBe($user);
});

test('uppercase variant matches', function () {
    $user = new User(['username' => 'admin']);

    expect(User::verifyExactUsernameMatch($user, 'ADMIN'))->toBe($user);
});

/**
 * Trailing/leading whitespace is a known family of collation-adjacent
 * traps (PADSPACE semantics for CHAR columns, though users.username is
 * VARCHAR); pin the behavior here so a future refactor can't drop into
 * a trim()-based comparison and reintroduce a folding side channel.
 */
test('trailing whitespace variant is rejected', function () {
    $user = new User(['username' => 'snipeitreport3']);

    expect(User::verifyExactUsernameMatch($user, 'snipeitreport3 '))->toBeNull();
});

test('leading whitespace variant is rejected', function () {
    $user = new User(['username' => 'snipeitreport3']);

    expect(User::verifyExactUsernameMatch($user, ' snipeitreport3'))->toBeNull();
});

test('different length variant is rejected', function () {
    $user = new User(['username' => 'admin']);

    expect(User::verifyExactUsernameMatch($user, 'administrator'))->toBeNull();
});

test('prefix variant is rejected', function () {
    $user = new User(['username' => 'administrator']);

    expect(User::verifyExactUsernameMatch($user, 'admin'))->toBeNull();
});

test('empty expected string against stored username is rejected', function () {
    $user = new User(['username' => 'admin']);

    expect(User::verifyExactUsernameMatch($user, ''))->toBeNull();
});

test('empty stored username against empty expected returns the user', function () {
    // Not a realistic identity but the helper must not throw on empty
    // strings; hash_equals accepts them as long as both sides match.
    $user = new User(['username' => '']);

    expect(User::verifyExactUsernameMatch($user, ''))->toBe($user);
});

test('null stored username is rejected', function () {
    // users.username is nullable in the schema. Cast to string inside the
    // helper coerces null to '' before comparing, so a stored null must
    // never match any non-empty external identifier.
    $user = new User(['username' => null]);

    expect(User::verifyExactUsernameMatch($user, 'anything'))->toBeNull();
});

/**
 * Cyrillic а (U+0430) is a common lookalike for Latin a (U+0061). Some
 * collation configurations fold Cyrillic to Latin for confusable-detection
 * purposes; the byte-exact guard must reject regardless.
 */
test('cyrillic lookalike variant is rejected', function () {
    $user = new User(['username' => 'admin']);

    // First 'а' is Cyrillic U+0430, not Latin U+0061.
    expect(User::verifyExactUsernameMatch($user, 'аdmin'))->toBeNull();
});

/**
 * Some uppercase Unicode characters lowercase to an ASCII letter but
 * leave themselves alone when uppercased, so a single-direction case
 * fold lets them impersonate the ASCII target. The double-direction
 * check rejects the lookalike while still accepting real case
 * differences from the IdP (covered by the case/uppercase tests above).
 */
test('kelvin sign variant is rejected', function () {
    $user = new User(['username' => 'mark']);

    // Final character is U+212A (KELVIN SIGN), not ASCII 'K'.
    expect(User::verifyExactUsernameMatch($user, "mar\u{212A}"))->toBeNull();
});
