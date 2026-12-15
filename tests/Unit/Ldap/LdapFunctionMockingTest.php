<?php

namespace Tests\Unit\Ldap;

use App\Models\Ldap;
use phpmock\phpunit\PHPMock;
use Tests\Support\LdapFunctionMocks;

pest()->group('ldap');

uses(PHPMock::class);

/**
 * The wrappers must exist before any test makes an unmocked LDAP call, or
 * PHP caches the native fallback and later mocks are ignored. Checking that
 * the bootstrap defined them is order-independent: no earlier test can
 * make this pass.
 */
test('ldap function mocks are defined before any test runs', function () {
    expect(LdapFunctionMocks::$definedBeforeAnyTest)->toBeTrue('LDAP function mocks must be defined in tests/bootstrap.php, before any test runs.');
});

/**
 * An unmocked call first, the way production code would make one, must
 * not stop a later mock from taking effect.
 */
test('ldap error can be mocked after an unmocked call', function () {
    if (! extension_loaded('ldap')) {
        $this->markTestSkipped('The LDAP extension is required to exercise native function fallback.');
    }

    $connection = \ldap_connect('ldap://localhost');
    Ldap::bindError($connection);

    $this->getFunctionMock('App\\Models', 'ldap_get_option')
        ->expects(test()->once())->willReturn(true);
    $this->getFunctionMock('App\\Models', 'ldap_error')
        ->expects(test()->once())->willReturn('Mocked LDAP error');

    $error = Ldap::bindError('dummy');

    expect($error)->toBe('Mocked LDAP error');
});
