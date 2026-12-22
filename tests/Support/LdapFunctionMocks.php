<?php

namespace Tests\Support;

use phpmock\Mock;

/**
 * Defines the App\Models\ldap_* function mocks once, from tests/bootstrap.php,
 * before any test runs. If a test made an unmocked LDAP call before a wrapper
 * existed, PHP would cache the native function for that call site and later
 * mocks would be ignored. Defining them at bootstrap means test order can't
 * cause that, and the flags below let a test prove it.
 */
class LdapFunctionMocks
{
    public const FUNCTIONS = [
        'ldap_bind',
        'ldap_connect',
        'ldap_count_entries',
        'ldap_error',
        'ldap_escape',
        'ldap_first_entry',
        'ldap_get_attributes',
        'ldap_get_dn',
        'ldap_get_entries',
        'ldap_get_option',
        'ldap_parse_result',
        'ldap_sasl_bind',
        'ldap_search',
        'ldap_set_option',
        'ldap_start_tls',
        'ldap_unbind',
    ];

    /**
     * Whether define() ran before the first test started, i.e. from the
     * bootstrap rather than from inside a test.
     */
    public static bool $definedBeforeAnyTest = false;

    private static bool $testsHaveStarted = false;

    /**
     * Called from Tests\TestCase::setUp(). Checking for a loaded class
     * instead depends on the runner: Pest loads TestCase before the bootstrap.
     */
    public static function markTestsStarted(): void
    {
        self::$testsHaveStarted = true;
    }

    /**
     * Define a wrapper for each function without enabling it: each test
     * supplies its own behavior, and a call with no active mock still goes
     * to the native function.
     */
    public static function define(): void
    {
        self::$definedBeforeAnyTest = ! self::$testsHaveStarted;

        foreach (self::FUNCTIONS as $ldapFunction) {
            $mock = new Mock('App\\Models', $ldapFunction, static fn (): bool => false);
            $mock->define();
        }
    }
}
