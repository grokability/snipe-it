<?php

namespace Tests\Unit\Ldap;

use App\Models\Ldap;
use phpmock\phpunit\PHPMock;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\LdapFunctionMocks;
use Tests\TestCase;

#[Group('ldap')]
class LdapFunctionMockingTest extends TestCase
{
    use PHPMock;

    /**
     * The wrappers must exist before any test makes an unmocked LDAP call, or
     * PHP caches the native fallback and later mocks are ignored. Checking that
     * the bootstrap defined them is order-independent: no earlier test can
     * make this pass.
     */
    public function test_ldap_function_mocks_are_defined_before_any_test_runs(): void
    {
        $this->assertTrue(
            LdapFunctionMocks::$definedBeforeAnyTest,
            'LDAP function mocks must be defined in tests/bootstrap.php, before any test runs.'
        );
    }

    /**
     * An unmocked call first, the way production code would make one, must
     * not stop a later mock from taking effect.
     */
    public function test_ldap_error_can_be_mocked_after_an_unmocked_call(): void
    {
        if (! extension_loaded('ldap')) {
            $this->markTestSkipped('The LDAP extension is required to exercise native function fallback.');
        }

        $connection = \ldap_connect('ldap://localhost');
        Ldap::bindError($connection);

        $this->getFunctionMock('App\\Models', 'ldap_get_option')
            ->expects($this->once())->willReturn(true);
        $this->getFunctionMock('App\\Models', 'ldap_error')
            ->expects($this->once())->willReturn('Mocked LDAP error');

        $error = Ldap::bindError('dummy');

        $this->assertSame('Mocked LDAP error', $error);
    }
}
