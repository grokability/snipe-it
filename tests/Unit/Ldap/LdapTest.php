<?php

namespace Tests\Unit\Ldap;

use App\Models\Ldap;
use App\Models\Setting;
use phpmock\phpunit\PHPMock;

pest()->group('ldap');

uses(PHPMock::class);

/**
 * Simulate a PHP build that has SASL support compiled in. Herd's
 * default macOS PHP and some Docker images don't, and the fix for
 * the "no SASL, hard crash" case gates shouldUseSaslExternal() on
 * function_exists('ldap_sasl_bind'). The mock has to intercept that
 * check so the SASL branch fires regardless of the CI PHP build.
 */
function mockSaslExternalAvailable(): void
{
    // The Ldap model gates shouldUseSaslExternal() on
    // function_exists('ldap_sasl_bind'), which php-mock can't
    // reliably intercept in this namespace. Use the class's test
    // seam instead to force availability on regardless of what
    // the CI PHP build actually supports.
    Ldap::setSaslExternalOverride(true);
}

/**
 * Redirect storage_path() to a per-test scratch directory.
 */
function useTempStoragePath(): void
{
    $tempStoragePath = sys_get_temp_dir().'/snipeit-ldap-'.uniqid('', true);

    test()->originalStoragePath = storage_path();
    test()->tempStoragePath = $tempStoragePath;
    mkdir($tempStoragePath, 0755, true);
    app()->useStoragePath($tempStoragePath);
}

beforeEach(function () {
    $this->originalStoragePath = null;
    $this->tempStoragePath = null;
});

afterEach(function () {
    Ldap::setSaslExternalOverride(null);

    if ($this->originalStoragePath !== null) {
        $this->app->useStoragePath($this->originalStoragePath);

        if ($this->tempStoragePath !== null && is_dir($this->tempStoragePath)) {
            foreach (glob($this->tempStoragePath.'/*') as $file) {
                @unlink($file);
            }
            @rmdir($this->tempStoragePath);
        }

        $this->originalStoragePath = null;
        $this->tempStoragePath = null;
    }
});

test('connect', function () {
    $this->settings->enableLdap();

    $ldap_connect = $this->getFunctionMock('App\\Models', 'ldap_connect');
    $ldap_connect->expects(test()->once())->willReturn('hello');

    $ldap_set_option = $this->getFunctionMock('App\\Models', 'ldap_set_option');
    $ldap_set_option->expects(test()->exactly(4));

    $blah = Ldap::connectToLdap();
    expect($blah)->toEqual('hello', "LDAP_connect should return 'hello'");
});

// other test cases - with/without client-side certs?
// with/without LDAP version 3?
// with/without ignore cert validation?
// test (and mock) ldap_start_tls() ?

test('bind admin', function () {
    $this->settings->enableLdap();
    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->once())->willReturn(true);
    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('bind bad', function () {
    $this->settings->enableLdap();
    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->once())->willReturn(false);
    $this->getFunctionMock('App\\Models', 'ldap_error')->expects(test()->once())->willReturn('exception');

    // bindError now also queries LDAP_OPT_DIAGNOSTIC_MESSAGE to surface
    // the server's real reason (see #19519). Mocked as returning true
    // without populating the by-ref $diag arg so the composed error
    // stays just the ldap_error message.
    $this->getFunctionMock('App\\Models', 'ldap_get_option')->expects(test()->once())->willReturn(true);
    test()->expectExceptionMessage('Could not bind to LDAP:');

    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('bind error returns just ldap error when diagnostic is empty', function () {
    // Regression for #19519 secondary issue: bindError should NEVER
    // suppress ldap_error; if no diagnostic is present, the composed
    // string is just the ldap_error text.
    $this->getFunctionMock('App\\Models', 'ldap_error')->expects(test()->once())->willReturn('Server Down');
    $this->getFunctionMock('App\\Models', 'ldap_get_option')->expects(test()->once())->willReturn(true);

    expect(Ldap::bindError('dummy'))->toBe('Server Down');
});

// other test cases - test donked password?

test('anonymous bind', function () {
    // todo - would be nice to introspect somehow to make sure the right parameters were passed?
    $this->settings->enableAnonymousLdap();
    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->once())->willReturn(true);
    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('bad anonymous bind', function () {
    $this->settings->enableAnonymousLdap();
    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->once())->willReturn(false);
    $this->getFunctionMock('App\\Models', 'ldap_error')->expects(test()->once())->willReturn('exception');

    // bindError now also queries LDAP_OPT_DIAGNOSTIC_MESSAGE; see the 'bind bad' test above.
    $this->getFunctionMock('App\\Models', 'ldap_get_option')->expects(test()->once())->willReturn(true);
    test()->expectExceptionMessage('Could not bind to LDAP:');

    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('bad encrypted password', function () {
    $this->settings->enableBadPasswordLdap();

    test()->expectExceptionMessage('Your app key has changed');
    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('sasl external bind when cert and key present without credentials', function () {
    // GH #19518: SASL EXTERNAL bind (auth via client TLS cert)
    // must route through ldap_sasl_bind, not ldap_bind. Auto-detect
    // fires when cert + key are populated AND both bind DN and
    // bind password are blank.
    $this->settings->enableLdap();
    $this->settings->set([
        'ldap_client_tls_cert' => 'CERT PEM',
        'ldap_client_tls_key' => 'KEY PEM',
        'ldap_uname' => '',
        'ldap_pword' => '',
    ]);

    mockSaslExternalAvailable();
    $this->getFunctionMock('App\\Models', 'ldap_sasl_bind')
        ->expects(test()->once())
        ->with('dummy', null, null, 'EXTERNAL')
        ->willReturn(true);
    $this->getFunctionMock('App\\Models', 'ldap_bind')
        ->expects(test()->never());

    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('sasl external bind failure surfaces error', function () {
    $this->settings->enableLdap();
    $this->settings->set([
        'ldap_client_tls_cert' => 'CERT PEM',
        'ldap_client_tls_key' => 'KEY PEM',
        'ldap_uname' => '',
        'ldap_pword' => '',
    ]);

    mockSaslExternalAvailable();
    $this->getFunctionMock('App\\Models', 'ldap_sasl_bind')
        ->expects(test()->once())
        ->willReturn(false);
    $this->getFunctionMock('App\\Models', 'ldap_error')
        ->expects(test()->once())
        ->willReturn('cert rejected');

    // bindError also queries LDAP_OPT_DIAGNOSTIC_MESSAGE (see #19519).
    $this->getFunctionMock('App\\Models', 'ldap_get_option')
        ->expects(test()->once())
        ->willReturn(true);
    test()->expectExceptionMessage('Could not bind to LDAP via SASL EXTERNAL');

    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('sasl external falls back to simple bind when php lacks sasl support', function () {
    // Guard against a PHP build compiled without SASL support (Herd's
    // default, some Docker images). shouldUseSaslExternal() has to
    // return false when ldap_sasl_bind is unavailable so the runtime
    // doesn't hit a "Call to undefined function ldap_sasl_bind()"
    // fatal. The wizard's warning banner covers the discoverability
    // side. This test covers the runtime-guard side.
    $this->settings->enableLdap();
    $this->settings->set([
        'ldap_client_tls_cert' => 'CERT PEM',
        'ldap_client_tls_key' => 'KEY PEM',
        'ldap_uname' => '',
        'ldap_pword' => '',
    ]);

    Ldap::setSaslExternalOverride(false);

    $this->getFunctionMock('App\\Models', 'ldap_sasl_bind')
        ->expects(test()->never());

    expect(Ldap::shouldUseSaslExternal(Setting::getSettings()))->toBeFalse();
    expect(Ldap::saslExternalAvailable())->toBeFalse();
});

test('simple bind still used when credentials are present', function () {
    // Regression guard: cert + key populated but the user has ALSO
    // filled in bind DN / password picks the simple-bind path, not
    // SASL EXTERNAL. Also the default configuration case for every
    // pre-#19518 install.
    $this->settings->enableLdap();

    $this->getFunctionMock('App\\Models', 'ldap_bind')
        ->expects(test()->once())
        ->willReturn(true);
    $this->getFunctionMock('App\\Models', 'ldap_sasl_bind')
        ->expects(test()->never());

    expect(Ldap::bindAdminToLdap('dummy'))->toBeNull();
});

test('find and bind', function () {
    $this->settings->enableLdap();

    $ldap_connect = $this->getFunctionMock('App\\Models', 'ldap_connect');
    $ldap_connect->expects(test()->exactly(3))->willReturn('hello');

    $ldap_set_option = $this->getFunctionMock('App\\Models', 'ldap_set_option');
    $ldap_set_option->expects(test()->exactly(12));

    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->exactly(2))->willReturn(true);

    $this->getFunctionMock('App\\Models', 'ldap_search')->expects(test()->exactly(1))->willReturn(true);

    $this->getFunctionMock('App\\Models', 'ldap_first_entry')->expects(test()->exactly(1))->willReturn(true);
    $this->getFunctionMock('App\\Models', 'ldap_unbind')->expects(test()->exactly(2));
    $this->getFunctionMock('App\\Models', 'ldap_count_entries')->expects(test()->once())->willReturn(1);
    $this->getFunctionMock('App\\Models', 'ldap_get_dn')->expects(test()->once())->willReturn('dn=FirstName Surname,ou=Org,dc=example,dc=com');

    $this->getFunctionMock('App\\Models', 'ldap_get_attributes')->expects(test()->exactly(1))->willReturn(
        [
            'count' => 1,
            0 => [
                'sn' => 'Surname',
                'firstname' => 'FirstName',
            ],
        ]
    );

    $results = Ldap::findAndBindUserLdap('username', 'password');
    expect($results)->toEqualCanonicalizing(['count' => 1, 0 => ['sn' => 'Surname', 'firstname' => 'FirstName']]);
});

test('find and bind bad password', function () {
    $this->settings->enableLdap();

    $ldap_connect = $this->getFunctionMock('App\\Models', 'ldap_connect');
    $ldap_connect->expects(test()->exactly(3))->willReturn('hello');

    $ldap_set_option = $this->getFunctionMock('App\\Models', 'ldap_set_option');
    $ldap_set_option->expects(test()->exactly(12));

    //
    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->exactly(3))->willReturn(
        true, /* initial admin connection for 'fast path' */
        false, /* the actual login for the user */
        false, /* the direct login for the user binding-as-themselves in the legacy path */
        true /* the admin login afterwards (which is weird and doesn't make sense) */
    );
    $this->getFunctionMock('App\\Models', 'ldap_unbind')->expects(test()->exactly(2));
    $this->getFunctionMock('App\\Models', 'ldap_error')->expects(test()->never())->willReturn('exception');
    $this->getFunctionMock('App\\Models', 'ldap_search')->expects(test()->exactly(1))->willReturn(false); // uhm?
    $this->getFunctionMock('App\\Models', 'ldap_count_entries')->expects(test()->exactly(1))->willReturn(1);
    $this->getFunctionMock('App\\Models', 'ldap_first_entry')->expects(test()->exactly(1))->willReturn(true);
    $this->getFunctionMock('App\\Models', 'ldap_get_attributes')->expects(test()->exactly(1))->willReturn(1);
    $this->getFunctionMock('App\\Models', 'ldap_get_dn')->expects(test()->exactly(1))->willReturn('dn=FirstName Surname,ou=Org,dc=example,dc=com');

    //        $this->getFunctionMock("App\\Models","ldap_error")->expects(test()->once())->willReturn("exception");

    //        $this->expectExceptionMessage("exception");
    $results = Ldap::findAndBindUserLdap('username', 'password');
    expect($results)->toBeFalse();
});

test('find and bind cannot find self', function () {
    $this->settings->enableLdap();

    $ldap_connect = $this->getFunctionMock('App\\Models', 'ldap_connect');
    $ldap_connect->expects(test()->exactly(2))->willReturn('hello');

    $ldap_set_option = $this->getFunctionMock('App\\Models', 'ldap_set_option');
    $ldap_set_option->expects(test()->exactly(8));

    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->exactly(2))->willReturn(true); // I think this is OK

    $this->getFunctionMock('App\\Models', 'ldap_search')->expects(test()->exactly(2))->willReturn(false); // uhm?
    $this->getFunctionMock('App\\Models', 'ldap_unbind')->expects(test()->once());
    $this->getFunctionMock('App\\Models', 'ldap_count_entries')->expects(test()->once())->willReturn(0);

    test()->expectExceptionMessage('Could not search LDAP:');
    $results = Ldap::findAndBindUserLdap('username', 'password');
    expect($results)->toBeFalse();
});

// maybe should do an AD test as well?

test('find ldap users', function () {
    $this->settings->enableLdap();

    $ldap_connect = $this->getFunctionMock('App\\Models', 'ldap_connect');
    $ldap_connect->expects(test()->once())->willReturn('hello');

    $ldap_set_option = $this->getFunctionMock('App\\Models', 'ldap_set_option');
    $ldap_set_option->expects(test()->exactly(4));

    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->once())->willReturn(true);

    $this->getFunctionMock('App\\Models', 'ldap_search')->expects(test()->once())->willReturn(['stuff']);

    $this->getFunctionMock('App\\Models', 'ldap_parse_result')->expects(test()->once())->willReturn(true);

    $this->getFunctionMock('App\\Models', 'ldap_get_entries')->expects(test()->once())->willReturn(['count' => 1]);

    $results = Ldap::findLdapUsers();

    expect($results)->toEqualCanonicalizing(['count' => 1]);
});

test('find ldap users paginated', function () {
    $this->settings->enableLdap();

    $ldap_connect = $this->getFunctionMock('App\\Models', 'ldap_connect');
    $ldap_connect->expects(test()->once())->willReturn('hello');

    $ldap_set_option = $this->getFunctionMock('App\\Models', 'ldap_set_option');
    $ldap_set_option->expects(test()->exactly(4));

    $this->getFunctionMock('App\\Models', 'ldap_bind')->expects(test()->once())->willReturn(true);

    $this->getFunctionMock('App\\Models', 'ldap_search')->expects(test()->exactly(2))->willReturn(['stuff']);

    $this->getFunctionMock('App\\Models', 'ldap_parse_result')->expects(test()->exactly(2))->willReturnCallback(
        function ($ldapconn, $search_results, $errcode, $matcheddn, $errmsg, $referrals, &$controls) {
            static $count = 0;
            if ($count == 0) {
                $count++;
                $controls[LDAP_CONTROL_PAGEDRESULTS]['value']['cookie'] = 'cookie';

                return ['count' => 1];
            } else {
                $controls = [];

                return ['count' => 1];
            }

        }
    );

    $this->getFunctionMock('App\\Models', 'ldap_get_entries')->expects(test()->exactly(2))->willReturn(['count' => 1]);

    $results = Ldap::findLdapUsers();

    expect($results)->toEqualCanonicalizing(['count' => 2]);
});

test('nonexistent tls file', function () {
    useTempStoragePath();
    $this->settings->enableLdap()->set(['ldap_client_tls_cert' => 'SAMPLE CERT TEXT']);
    $certfile = Setting::get_client_side_cert_path();
    $this->assertStringEqualsFile($certfile, 'SAMPLE CERT TEXT');
});

test('stale tls file', function () {
    useTempStoragePath();
    file_put_contents(Setting::get_client_side_cert_path(), 'STALE CERT FILE');
    sleep(1); // FIXME - this is going to slow down tests
    $this->settings->enableLdap()->set(['ldap_client_tls_cert' => 'SAMPLE CERT TEXT']);
    $certfile = Setting::get_client_side_cert_path();
    $this->assertStringEqualsFile($certfile, 'SAMPLE CERT TEXT');
});

test('fresh tls file', function () {
    useTempStoragePath();
    $this->settings->enableLdap()->set(['ldap_client_tls_cert' => 'SAMPLE CERT TEXT']);
    $client_side_cert_path = Setting::get_client_side_cert_path();
    file_put_contents($client_side_cert_path, 'WEIRDLY UPDATED CERT FILE');
    clearstatcache();

    // the system should respect our cache-file, since the settings haven't been updated
    $possibly_recached_cert_file = Setting::get_client_side_cert_path(); // this should *NOT* re-cache from the Settings
    $this->assertStringEqualsFile($possibly_recached_cert_file, 'WEIRDLY UPDATED CERT FILE');
});
