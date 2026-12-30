<?php

namespace Tests\Feature\Mcp;

use App\Enums\McpScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\TransientToken;
use Tests\TestCase;

/**
 * Pins the RejectMcpOnlyTokensOnRestApi middleware against the real
 * Passport 13 bearer path, where the TokenGuard attaches an
 * AccessToken value object instead of a Token eloquent model.
 *
 * Two shapes to tell apart on the empty-scope branch:
 *   - Personal access tokens (issuing client has personal_access_client
 *     set). These are the intended full-power REST credential and
 *     stay allowed.
 *   - Authorization-code tokens minted with no scope parameter. These
 *     are not REST credentials and must be refused with the same 403
 *     the mcp:*-only path returns.
 *
 * These tests exercise /api/v1/users/me because it's authenticated-only,
 * needs no model setup, and a 200 response proves the token slipped
 * through.
 */
class RejectMcpOnlyTokensOnRestApiTest extends TestCase
{
    public function test_mcp_only_token_is_refused_on_rest_api(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, McpScope::Read->value]);

        $this->getJson(route('api.users.me'))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_mcp_write_only_token_is_refused_on_rest_api(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, McpScope::Write->value]);

        $this->getJson(route('api.users.me'))->assertForbidden();
    }

    public function test_hybrid_token_with_non_mcp_scope_is_allowed(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, 'users.view']);

        $this->getJson(route('api.users.me'))->assertOk();
    }

    public function test_empty_scope_personal_access_token_is_allowed(): void
    {
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClient(personalAccess: true);

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson(route('api.users.me'))->assertOk();
    }

    public function test_empty_scope_loopback_oauth_token_is_refused(): void
    {
        // A self.api-denied user could still register their own
        // loopback OAuth client (auto-approved at DCR time as a dev
        // convenience), consent to themselves, and get an empty-scope
        // bearer. Loopback is deliberately NOT treated as first-party
        // trust at REST time, so this stays refused.
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClient(personalAccess: false, redirect: 'http://localhost/callback');

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson(route('api.users.me'))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_empty_scope_token_from_dcr_registered_trusted_scheme_client_is_refused(): void
    {
        // Dynamic Client Registration (POST /oauth/register) is
        // unauthenticated and auto-approves any client whose redirect
        // URI matches a trusted scheme such as
        // com.grokability.snipeitmobile. Pre-fix, the middleware then
        // treated any token from that client as first-party, so a
        // self.api-denied user could register their own client with
        // the shipped scheme and mint an empty-scope bearer that
        // bypassed the REST fence. First-party trust now requires the
        // client row to carry a user_id (admin-provisioned), so DCR
        // clients can't inherit the trust regardless of scheme.
        $user = User::factory()->create();
        $client = $this->seedOauthClient(
            personalAccess: false,
            redirect: 'com.grokability.snipeitmobile://oauth/callback',
        );

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson(route('api.users.me'))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_empty_scope_token_from_admin_provisioned_trusted_scheme_client_is_allowed(): void
    {
        // A client created through the OAuth Clients settings page by
        // an authenticated superuser carries that superuser's id on
        // the row, matching the first-party trust requirement.
        // Combined with a trusted redirect scheme, its empty-scope
        // tokens are the shape the real Snipe-IT mobile app is
        // expected to produce once an admin has set up the client.
        $superuser = User::factory()->superuser()->create();
        $client = $this->seedOauthClient(
            personalAccess: false,
            redirect: 'com.grokability.snipeitmobile://oauth/callback',
            userId: $superuser->id,
        );

        Passport::actingAs($superuser, [], 'api', $client);

        $this->getJson(route('api.users.me'))->assertOk();
    }

    public function test_docker_schema_pat_with_personal_access_only_grant_is_allowed(): void
    {
        // Passport 13 schema does not carry the personal_access_client
        // column. A fresh PAT client on that schema has
        // grant_types = ['personal_access'] and nothing else. Scopeless
        // tokens it issues are legitimate PATs and must pass.
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClientWithGrantTypes(
            personalAccessFlag: false,
            grantTypes: ['personal_access'],
        );

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson(route('api.users.me'))->assertOk();
    }

    public function test_grant_mix_client_empty_scope_token_is_refused_on_rest_api(): void
    {
        // Issue reported 2026-12-04: #20217 widened the PAT test from
        // "personal_access_client flag set" to "or grant_types contain
        // personal_access". A grant-mix client whose stored grant_types
        // list personal_access alongside authorization_code or password
        // is NOT a personal access client, but under #20217 its
        // scopeless auth_code/password tokens passed the REST guard
        // with full read/write. Tighten the check to require
        // grant_types to be EXACTLY ['personal_access'] and refuse
        // tokens from grant-mix clients.
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClientWithGrantTypes(
            personalAccessFlag: false,
            grantTypes: ['authorization_code', 'personal_access'],
        );

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson(route('api.users.me'))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_grant_mix_client_with_password_grant_also_refused_on_rest_api(): void
    {
        // Same defect as above, resource-owner-password-grant shape.
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClientWithGrantTypes(
            personalAccessFlag: false,
            grantTypes: ['password', 'personal_access'],
        );

        Passport::actingAs($user, [], 'api', $client);

        $this->getJson(route('api.users.me'))
            ->assertForbidden()
            ->assertJsonPath('status', 'error');
    }

    public function test_session_bound_transient_token_is_allowed(): void
    {
        // A web-authenticated user calling /api/v1/* via the
        // `snipeit_passport_token` cookie attaches a TransientToken
        // on the user, which implements ScopeAuthorizable but carries
        // empty scopes and no client. The middleware must not treat
        // that shape as an unauthorized OAuth-flow token.
        $user = User::factory()->superuser()->create();
        $this->actingAs($user, 'api');
        auth('api')->user()->withAccessToken(new TransientToken);

        $this->getJson(route('api.users.me'))->assertOk();
    }

    /**
     * Seed an OAuth client with an explicit `grant_types` column
     * value, simulating Passport 13's schema (the column is part of
     * Passport 13 but not Snipe-IT's legacy oauth_clients migration).
     * Adds the column on the fly if the test DB doesn't carry it
     * yet so this helper works on both schemas.
     *
     * @param  array<int, string>  $grantTypes
     */
    private function seedOauthClientWithGrantTypes(
        bool $personalAccessFlag,
        array $grantTypes,
        string $redirect = 'http://localhost/callback',
    ): Client {
        if (! \Illuminate\Support\Facades\Schema::hasColumn('oauth_clients', 'grant_types')) {
            \Illuminate\Support\Facades\Schema::table('oauth_clients', function ($table) {
                $table->text('grant_types')->nullable();
            });
        }

        $id = (string) Str::uuid();

        DB::table('oauth_clients')->insert([
            'id' => $id,
            'user_id' => null,
            'name' => 'Grant-mix OAuth Client',
            'secret' => 'secret',
            'redirect' => $redirect,
            'personal_access_client' => $personalAccessFlag,
            'password_client' => false,
            'revoked' => false,
            'grant_types' => json_encode($grantTypes),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Passport::client()->newQuery()->findOrFail($id);
    }

    private function seedOauthClient(bool $personalAccess, string $redirect = 'http://localhost/callback', ?int $userId = null): Client
    {
        $id = (string) Str::uuid();

        DB::table('oauth_clients')->insert([
            'id' => $id,
            'user_id' => $userId,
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
