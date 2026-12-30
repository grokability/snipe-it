<?php

use App\Models\User;
use App\Services\Saml;
use App\Services\Saml\SamlNonceStore;
use Illuminate\Support\Facades\DB;

/**
 * Regression coverage for the SAML replay-protection fix. Four
 * defects shipped together:
 *
 *  1. `SamlNonce::$fillable` named `not_on_or_after` while the
 *     column is `not_valid_after`. Mass-assign stripped the field,
 *     leaving the NOT NULL column to coerce to the MySQL zero
 *     datetime on default non-strict installs (and to fail INSERT
 *     outright on strict mode). Model deleted entirely in favor
 *     of the `SamlNonceStore` service so the mass-assign surface
 *     no longer exists to drift.
 *  2. The pruner compared `not_valid_after` against local
 *     `now()`, skewing the cutoff on non-UTC APP_TIMEZONE.
 *  3. `loginViaSaml` suppressed undefined-key notices on
 *     `assertionNotOnOrAfter` with `@`, falling through to a
 *     Carbon-now construction that then aborted as "expired".
 *     Missing nonces now reject with a clear error up front.
 *  4. The nonce-recording path caught generic `\Exception` and
 *     treated any DB error as a replay, masking real operational
 *     problems behind the replay-rejection message. The service
 *     now distinguishes unique-constraint violations (the only
 *     real replay signal) from other `QueryException` shapes.
 */
test('samlnoncestore records a nonce on first use', function () {
    $recorded = app(SamlNonceStore::class)->recordAsUsed('pest-nonce-first', now()->addMinutes(30));

    expect($recorded)->toBeTrue();
    expect(DB::table('saml_nonces')->where('nonce', 'pest-nonce-first')->exists())->toBeTrue();
});

test('samlnoncestore refuses a duplicate nonce with a false return', function () {
    $store = app(SamlNonceStore::class);
    $store->recordAsUsed('pest-nonce-dup', now()->addMinutes(30));

    $secondAttempt = $store->recordAsUsed('pest-nonce-dup', now()->addMinutes(30));

    expect($secondAttempt)->toBeFalse();
});

test('samlnoncestore prunes expired nonces and retains live ones', function () {
    $store = app(SamlNonceStore::class);
    $store->recordAsUsed('pest-nonce-live', now()->addMinutes(30));
    $store->recordAsUsed('pest-nonce-expired', now()->subMinutes(30));

    $store->clearExpired();

    expect(DB::table('saml_nonces')->where('nonce', 'pest-nonce-live')->exists())->toBeTrue();
    expect(DB::table('saml_nonces')->where('nonce', 'pest-nonce-expired')->exists())->toBeFalse();
});

test('saml clear expired nonces command delegates to the store', function () {
    app(SamlNonceStore::class)->recordAsUsed('pest-nonce-cmd-expired', now()->subMinutes(30));

    $this->artisan('saml:clear_expired_nonces')->assertExitCode(0);

    expect(DB::table('saml_nonces')->where('nonce', 'pest-nonce-cmd-expired')->exists())->toBeFalse();
});

test('login via saml rejects session data missing the assertion id', function () {
    // SAML 2.0 §2.3.3 requires an `ID` attribute on every
    // `<saml:Assertion>`. A conforming IdP always emits one and
    // onelogin/php-saml rejects the response before reaching this
    // path if the attribute is absent. Guard anyway: if a
    // non-conforming or hostile intermediary reaches the controller
    // with a nonce-less session payload, abort with a clear 400.
    // Setup middleware redirects every GET to /setup when the users
    // table is empty, so the controller never runs.
    User::factory()->create();

    // The real Saml service's constructor loads OneLogin_Saml2_Auth
    // settings from the DB and disables itself if IdP metadata is
    // absent. Stub it so loginViaSaml takes the enabled branch.
    $samlStub = \Mockery::mock(Saml::class);
    $samlStub->shouldReceive('isEnabled')->andReturn(true);
    $this->app->instance(Saml::class, $samlStub);

    $this->withSession([
        'saml_login' => [
            'nonce' => null,
            'assertionNotOnOrAfter' => now()->addMinutes(30)->timestamp,
        ],
    ])->get(route('login'))
        ->assertStatus(400);
});

test('login via saml rejects session data missing the assertion expiration', function () {
    // Assertions without a `NotOnOrAfter` cannot have replay
    // protection applied and must not establish a session. Clear
    // 400 instead of the pre-fix "expired" misdirection.
    // Setup middleware redirects every GET to /setup when the users
    // table is empty, so the controller never runs.
    User::factory()->create();

    // The real Saml service's constructor loads OneLogin_Saml2_Auth
    // settings from the DB and disables itself if IdP metadata is
    // absent. Stub it so loginViaSaml takes the enabled branch.
    $samlStub = \Mockery::mock(Saml::class);
    $samlStub->shouldReceive('isEnabled')->andReturn(true);
    $this->app->instance(Saml::class, $samlStub);

    $this->withSession([
        'saml_login' => [
            'nonce' => 'pest-nonce-no-expiry',
            'assertionNotOnOrAfter' => null,
        ],
    ])->get(route('login'))
        ->assertStatus(400);
});
