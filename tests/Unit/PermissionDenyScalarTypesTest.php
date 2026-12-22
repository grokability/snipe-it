<?php

namespace Tests\Unit;

use App\Models\User;
use Tests\TestCase;

/**
 * Permissions can be written through surfaces that persist scalar values
 * differently (web form posts strings, API consumers often post ints).
 * The explicit deny sentinel -1 must register as "denied" regardless of
 * which scalar type is on the blob.
 */
class PermissionDenyScalarTypesTest extends TestCase
{
    public function test_string_minus_one_is_treated_as_deny(): void
    {
        $user = User::factory()->make(['permissions' => json_encode(['licenses.keys' => '-1'])]);

        $this->assertTrue($user->isPermissionExplicitlyDenied('licenses.keys'));
    }

    public function test_integer_minus_one_is_treated_as_deny(): void
    {
        $user = User::factory()->make(['permissions' => json_encode(['licenses.keys' => -1])]);

        $this->assertTrue($user->isPermissionExplicitlyDenied('licenses.keys'));
    }

    public function test_grant_values_are_not_treated_as_deny(): void
    {
        foreach (['1', 1, '0', 0] as $granted) {
            $user = User::factory()->make(['permissions' => json_encode(['licenses.keys' => $granted])]);

            $this->assertFalse(
                $user->isPermissionExplicitlyDenied('licenses.keys'),
                'permission value '.var_export($granted, true).' should not read as deny',
            );
        }
    }

    public function test_missing_section_is_not_a_deny(): void
    {
        $user = User::factory()->make(['permissions' => json_encode(['other.section' => '-1'])]);

        $this->assertFalse($user->isPermissionExplicitlyDenied('licenses.keys'));
    }

    public function test_null_permissions_blob_is_not_a_deny(): void
    {
        $user = User::factory()->make(['permissions' => null]);

        $this->assertFalse($user->isPermissionExplicitlyDenied('licenses.keys'));
    }
}
