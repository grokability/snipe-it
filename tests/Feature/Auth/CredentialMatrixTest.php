<?php

namespace Tests\Feature\Auth;

use App\Enums\McpScope;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;
use Laravel\Passport\TransientToken;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Credential-shape matrix for /api/v1 access.
 *
 * Every legitimate way a client can authenticate against Snipe-IT's
 * REST API has one row here, and every row asserts the exact status
 * that credential shape is expected to receive against a minimal
 * authenticated endpoint. Any middleware change that breaks a legitimate
 * shape - or opens one we deliberately refuse - fails this test loudly
 * before it merges.
 *
 * Adding a new credential shape: add one row to credentialMatrix() and
 * one private setup method. The setup methods are intentionally small
 * so the reviewable diff when a gate changes is a one-line status flip
 * next to the shape that broke, not a buried assertion in a sprawling
 * test.
 *
 * /api/v1/users/me is the probe endpoint because it needs no model
 * setup, is authenticated-only, and a 200 proves the credential made
 * it past every gate.
 */
class CredentialMatrixTest extends TestCase
{
    #[Test]
    #[DataProvider('credentialMatrix')]
    public function credential_shape_reaches_rest_api_as_expected(string $setupMethod, int $expectedStatus): void
    {
        $this->{$setupMethod}();

        $this->getJson(route('api.users.me'))->assertStatus($expectedStatus);
    }

    public static function credentialMatrix(): array
    {
        return [
            'web session via api guard, superuser' => ['setupWebSessionSuperuser', 200],
            'personal access token, empty scopes' => ['setupPatEmptyScopes', 200],
            'session-bound transient token' => ['setupSessionBoundTransientToken', 200],
            'oauth token, mcp:* scopes only' => ['setupOauthMcpOnlyScopes', 403],
            'oauth token, hybrid mcp + non-mcp scopes' => ['setupOauthHybridScopes', 200],
            'oauth token, non-mcp scope only' => ['setupOauthNonMcpScope', 200],
            'oauth token, empty scopes from admin-provisioned first-party client' => ['setupOauthEmptyScopesAdminProvisionedFirstParty', 200],
            'oauth token, empty scopes from DCR-registered first-party scheme' => ['setupOauthEmptyScopesDcrTrustedScheme', 403],
            'oauth token, empty scopes from loopback client' => ['setupOauthEmptyScopesLoopback', 403],
        ];
    }

    private function setupWebSessionSuperuser(): void
    {
        $this->actingAsForApi(User::factory()->superuser()->create());
    }

    private function setupPatEmptyScopes(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [], 'api', $this->seedClient(personalAccess: true));
    }

    private function setupSessionBoundTransientToken(): void
    {
        $user = User::factory()->superuser()->create();
        $this->actingAs($user, 'api');
        auth('api')->user()->withAccessToken(new TransientToken);
    }

    private function setupOauthMcpOnlyScopes(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, McpScope::Read->value]);
    }

    private function setupOauthHybridScopes(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, [McpScope::Session->value, 'users.view']);
    }

    private function setupOauthNonMcpScope(): void
    {
        $user = User::factory()->superuser()->create();
        Passport::actingAs($user, ['users.view']);
    }

    private function setupOauthEmptyScopesAdminProvisionedFirstParty(): void
    {
        // Admin-provisioned clients carry the creating superuser's id
        // on the oauth_clients row, which is the precondition for
        // first-party trust alongside a matching redirect scheme.
        $superuser = User::factory()->superuser()->create();
        $client = $this->seedClient(
            personalAccess: false,
            redirect: 'com.grokability.snipeitmobile://oauth/callback',
            userId: $superuser->id,
        );
        Passport::actingAs($superuser, [], 'api', $client);
    }

    private function setupOauthEmptyScopesDcrTrustedScheme(): void
    {
        // Dynamic Client Registration creates clients with user_id
        // null, so even when they declare one of the trusted redirect
        // schemes they do not inherit first-party trust. GHSA-gf3v.
        $user = User::factory()->create();
        $client = $this->seedClient(
            personalAccess: false,
            redirect: 'com.grokability.snipeitmobile://oauth/callback',
        );
        Passport::actingAs($user, [], 'api', $client);
    }

    private function setupOauthEmptyScopesLoopback(): void
    {
        $user = User::factory()->superuser()->create();
        $client = $this->seedClient(personalAccess: false, redirect: 'http://localhost/callback');
        Passport::actingAs($user, [], 'api', $client);
    }

    private function seedClient(bool $personalAccess, string $redirect = 'http://localhost/callback', ?int $userId = null): Client
    {
        $id = (string) Str::uuid();

        DB::table('oauth_clients')->insert([
            'id' => $id,
            'user_id' => $userId,
            'name' => $personalAccess ? 'Matrix PAT Client' : 'Matrix OAuth Client',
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
