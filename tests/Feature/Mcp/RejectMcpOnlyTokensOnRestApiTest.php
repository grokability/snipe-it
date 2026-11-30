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

    public function test_empty_scope_authorization_code_token_is_refused(): void
    {
        $user = User::factory()->superuser()->create();
        $client = $this->seedOauthClient(personalAccess: false);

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

    private function seedOauthClient(bool $personalAccess): Client
    {
        $id = (string) Str::uuid();

        DB::table('oauth_clients')->insert([
            'id' => $id,
            'user_id' => null,
            'name' => $personalAccess ? 'PAT Client' : 'OAuth Client',
            'secret' => 'secret',
            'redirect' => 'http://localhost/callback',
            'personal_access_client' => $personalAccess,
            'password_client' => false,
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Passport::client()->newQuery()->findOrFail($id);
    }
}
