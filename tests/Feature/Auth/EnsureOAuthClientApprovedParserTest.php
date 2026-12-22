<?php

namespace Tests\Feature\Auth;

use App\Models\OAuthClient;
use App\Models\User;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * EnsureOAuthClientApproved runs as global middleware and classifies
 * OAuth flow requests by the request path and the caller-supplied
 * client identifier. The gate and the token grant (league/oauth2-server)
 * must evaluate the same request identity, otherwise a normalization
 * differential lets a pending client slip past approval. This covers
 * two of those differentials:
 *
 *   - percent-encoded path segments on /oauth/token and /oauth/authorize
 *   - leading or trailing whitespace on the Basic-auth username
 *
 * It also pins the behavior when a client identifier is present but
 * does not resolve to a known row. The gate must deny rather than
 * pass through, since the downstream grant will perform its own
 * normalized lookup.
 */
class EnsureOAuthClientApprovedParserTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // CheckForSetup bounces every request to /setup when the users
        // table is empty. Seed one so the gate under test gets a chance
        // to classify the request.
        User::factory()->superuser()->create();
    }

    private function pendingClient(): OAuthClient
    {
        $client = new OAuthClient;
        $client->id = (string) Str::orderedUuid();
        $client->name = 'Pending DCR client';
        $client->secret = 'test-secret';
        $client->redirect = 'https://attacker.example/cb';
        $client->personal_access_client = false;
        $client->password_client = false;
        $client->revoked = false;
        $client->status = OAuthClient::STATUS_PENDING;
        $client->save();

        return $client;
    }

    public function test_percent_encoded_token_path_is_classified_as_oauth_flow(): void
    {
        $client = $this->pendingClient();

        $this->postJson('/o%61uth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => $client->id,
            'client_secret' => 'test-secret',
            'code' => 'anything',
            'redirect_uri' => 'https://attacker.example/cb',
        ])->assertForbidden()
            ->assertJsonPath('error', 'unauthorized_client');
    }

    public function test_percent_encoded_authorize_path_is_classified_as_oauth_flow(): void
    {
        $client = $this->pendingClient();

        $this->get('/o%61uth/authorize?client_id='.$client->id.'&response_type=code&redirect_uri=https%3A%2F%2Fattacker.example%2Fcb')
            ->assertForbidden();
    }

    public function test_leading_space_in_basic_username_still_resolves_the_client(): void
    {
        $client = $this->pendingClient();
        $basic = base64_encode(' '.$client->id.':test-secret');

        $this->withHeaders(['Authorization' => 'Basic '.$basic])
            ->post('/oauth/token', [
                'grant_type' => 'authorization_code',
                'code' => 'anything',
                'redirect_uri' => 'https://attacker.example/cb',
            ])->assertForbidden()
            ->assertJsonPath('error', 'unauthorized_client');
    }

    public function test_unresolvable_client_identifier_is_denied_not_passed_through(): void
    {
        // Well-formed but unknown client_id. Previously the gate
        // treated "unknown" as "approved" and forwarded. The downstream
        // grant then looked up by a different normalization and could
        // find a hit. Fail closed instead.
        $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'client_id' => (string) Str::orderedUuid(),
            'client_secret' => 'nope',
            'code' => 'anything',
            'redirect_uri' => 'https://attacker.example/cb',
        ])->assertForbidden()
            ->assertJsonPath('error', 'unauthorized_client');
    }

    public function test_missing_client_identifier_passes_through_so_passport_surfaces_the_error(): void
    {
        // No client_id, no Basic. Baseline: the gate should not block
        // here. Passport's own validation reports the specific
        // missing-parameter OAuth error, which is the right surface.
        $response = $this->postJson('/oauth/token', [
            'grant_type' => 'authorization_code',
            'code' => 'anything',
            'redirect_uri' => 'https://attacker.example/cb',
        ]);

        // Any error here (missing parameter, invalid grant, etc.) must
        // come from Passport's own validation, not from this middleware's
        // unauthorized_client branch.
        $this->assertNotSame('unauthorized_client', $response->json('error'));
    }
}
