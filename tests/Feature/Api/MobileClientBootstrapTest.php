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
}
