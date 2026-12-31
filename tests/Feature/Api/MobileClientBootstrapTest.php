<?php

namespace Tests\Feature\Api;

use App\Models\Setting;
use App\Models\User;
use Laravel\Passport\Client;
use Tests\TestCase;

/**
 * GET /api/v1/client bootstraps the shared Snipe-IT Mobile App OAuth
 * client on first call and returns its public client_id on every
 * subsequent call. Previously matched on a `redirect` column that
 * Passport 12+ removed in favor of `redirect_uris` (JSON), so fresh
 * Docker installs 500'd on the first mobile sign-in (issue #20278).
 */
class MobileClientBootstrapTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Pass CheckForSetup so the route reaches the handler.
        Setting::factory()->create();
        User::factory()->superuser()->create();
    }

    public function test_creates_mobile_client_when_none_exists(): void
    {
        $this->assertDatabaseMissing('oauth_clients', ['name' => 'Snipe-IT Mobile App']);

        $response = $this->getJson('/api/v1/client')->assertOk();

        $clientId = $response->json('client_id');
        $this->assertNotEmpty($clientId);

        $client = Client::findOrFail($clientId);
        $this->assertSame('Snipe-IT Mobile App', $client->name);
        $this->assertSame(['com.grokability.snipeitmobile://home'], $client->redirect_uris);
        $this->assertNull($client->secret, 'Mobile is a PKCE/public client and must have a null secret.');
    }

    public function test_is_idempotent_on_repeat_calls(): void
    {
        $first = $this->getJson('/api/v1/client')->assertOk()->json('client_id');
        $second = $this->getJson('/api/v1/client')->assertOk()->json('client_id');

        $this->assertSame($first, $second);
        $this->assertSame(1, Client::where('name', 'Snipe-IT Mobile App')->count());
    }

    /**
     * Regression for GHSA-28p8-jqqh-c26c: an unauthenticated attacker
     * can register an OAuth client named "Snipe-IT Mobile App" via
     * DCR (`POST /oauth/register`). Before the fix, that attacker row
     * could be returned by `GET /api/v1/client` whenever its primary
     * key sorted before the real first-party client, breaking every
     * new mobile sign-in. The fix filters on `registered_ip IS NULL`
     * (DCR always sets it) plus the exact first-party redirect URI.
     */
    public function test_dcr_registered_impostor_is_ignored_even_when_name_matches(): void
    {
        // Attacker row via DCR: same name, `registered_ip` set.
        $impostor = Client::query()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Snipe-IT Mobile App',
            'redirect' => 'com.grokability.snipeitmobile://home',
            'registered_ip' => '198.51.100.7',
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => false,
        ]);

        $returned = $this->getJson('/api/v1/client')->assertOk()->json('client_id');

        $this->assertNotSame($impostor->id, $returned);

        $returnedClient = Client::findOrFail($returned);
        $this->assertNull(
            $returnedClient->registered_ip,
            'A DCR-registered client (non-null registered_ip) must never be returned here.',
        );
    }

    public function test_dcr_registered_impostor_is_ignored_when_redirect_uri_differs(): void
    {
        // Attacker registers with the same name but a different redirect URI.
        $impostor = Client::query()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Snipe-IT Mobile App',
            'redirect' => 'http://attacker.example/cb',
            'registered_ip' => '198.51.100.8',
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => false,
        ]);

        $returned = $this->getJson('/api/v1/client')->assertOk()->json('client_id');

        $this->assertNotSame($impostor->id, $returned);
    }

    public function test_revoked_first_party_client_is_skipped(): void
    {
        // Admin-revoked first-party client must not keep being returned.
        // Bootstrapping should mint a fresh one instead.
        $revoked = Client::query()->create([
            'id' => (string) \Illuminate\Support\Str::uuid(),
            'name' => 'Snipe-IT Mobile App',
            'redirect' => 'com.grokability.snipeitmobile://home',
            'registered_ip' => null,
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => true,
        ]);

        $returned = $this->getJson('/api/v1/client')->assertOk()->json('client_id');

        $this->assertNotSame($revoked->id, $returned);
    }

    public function test_self_created_client_is_attributed_to_a_superuser(): void
    {
        // Follows the user_id-not-null invariant that RejectMcpOnlyTokensOnRestApi
        // uses to classify first-party clients. A null-user_id client makes
        // every issued token 403 on /api/v1/*.
        $clientId = $this->getJson('/api/v1/client')->assertOk()->json('client_id');

        $client = Client::findOrFail($clientId);
        $this->assertNotNull(
            $client->user_id,
            'Bootstrapped mobile app client must carry a user_id so its tokens pass the first-party REST gate.',
        );
    }
}
