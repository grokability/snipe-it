<?php

namespace Tests\Feature\Scim;

use App\Enums\McpScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * These tests prove that both guards fire on SCIM
 * endpoints with the same semantics they already have on the REST
 * API, plus baselines proving the legitimate SCIM-via-PAT flow still
 * works.
 */
class ScimTokenScopeAndTwoFactorGuardTest extends TestCase
{
    public function test_mcp_read_only_token_is_refused_on_scim_users(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, McpScope::Read->value]);

        $this->getJson('/scim/v2/Users')->assertForbidden();
    }

    public function test_mcp_handshake_only_token_is_refused_on_scim_users(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value]);

        $this->getJson('/scim/v2/Users')->assertForbidden();
    }

    public function test_mcp_write_only_token_is_refused_on_scim_groups(): void
    {
        // The specific escalation the reporter demonstrated: a
        // write-capable MCP token adding any user to a superuser
        // permission group via `PATCH /scim/v2/Groups/{id}`.
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, McpScope::Write->value]);

        $this->getJson('/scim/v2/Groups')->assertForbidden();
    }

    public function test_mcp_only_token_is_refused_on_scim_me(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, McpScope::Read->value]);

        $this->getJson('/scim/v2/Me')->assertForbidden();
    }

    public function test_hybrid_token_with_non_mcp_scope_is_allowed_on_scim(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, 'users.view']);

        $this->getJson('/scim/v2/Users')->assertOk();
    }

    public function test_personal_access_token_passes_the_scim_scope_gate(): void
    {
        // The legitimate SCIM-via-PAT integration path must keep
        // working. A PAT carries empty scopes by design but is issued
        // from a personal_access_client, so the guard accepts it.
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClient(personalAccess: true);

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson('/scim/v2/Users')->assertOk();
    }

    public function test_empty_scope_loopback_oauth_token_is_refused_on_scim(): void
    {
        // Loopback is deliberately not first-party trust on REST,
        // and the same must hold on SCIM.
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClient(personalAccess: false, redirect: 'http://localhost/callback');

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson('/scim/v2/Users')->assertForbidden();
    }

    public function test_pat_owned_by_a_two_factor_delinquent_superuser_is_refused_when_2fa_is_required(): void
    {
        $this->settings->set(['two_factor_enabled' => '2']);

        $user = User::factory()->superuser()->create([
            'two_factor_enrolled' => 0,
            'two_factor_optin' => 0,
        ]);
        $client = $this->seedOauthClient(personalAccess: true);

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson('/scim/v2/Users')->assertForbidden();
    }

    public function test_pat_owned_by_an_enrolled_superuser_passes_the_2fa_gate(): void
    {
        $this->settings->set(['two_factor_enabled' => '2']);

        $user = User::factory()->superuser()->create([
            'two_factor_enrolled' => 1,
            'two_factor_optin' => 1,
        ]);
        $client = $this->seedOauthClient(personalAccess: true);

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson('/scim/v2/Users')->assertOk();
    }

    public function test_pat_owned_by_a_delinquent_user_still_works_when_2fa_is_off(): void
    {
        // With 2FA disabled, the enrollment gate must not refuse
        // callers.
        $this->settings->set(['two_factor_enabled' => '0']);

        $user = User::factory()->superuser()->create([
            'two_factor_enrolled' => 0,
            'two_factor_optin' => 0,
        ]);
        $client = $this->seedOauthClient(personalAccess: true);

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson('/scim/v2/Users')->assertOk();
    }

    private function seedOauthClient(bool $personalAccess, string $redirect = 'http://localhost/callback'): Client
    {
        $id = (string) Str::uuid();

        DB::table('oauth_clients')->insert([
            'id' => $id,
            'user_id' => null,
            'name' => $personalAccess ? 'PAT Client' : 'OAuth Client',
            'secret' => 'secret',
            'redirect' => $redirect,
            'personal_access_client' => $personalAccess,
            'password_client' => false,
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Passport::client()->newQuery()->findOrFail($id);
    }
}
