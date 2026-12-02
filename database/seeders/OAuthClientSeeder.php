<?php

namespace Database\Seeders;

use App\Models\OAuthClient;
use Illuminate\Database\Seeder;

/**
 * Pre-seeds MCP OAuth clients the demo instance should treat as
 * already-approved, so demo users do not have to bounce through the
 * pending-client approval queue the first time they connect.
 *
 * Production ships with an empty baseline. Any additions here should
 * be first-party integrations with publicly-known callback URLs.
 */
class OAuthClientSeeder extends Seeder
{
    public function run(): void
    {
        $clients = [
            [
                'name' => 'Claude.ai',
                'redirect' => 'https://claude.ai/api/mcp/auth_callback',
            ],
            [
                'name' => 'ChatGPT',
                'redirect' => 'https://chatgpt.com/connector_platform_oauth_redirect',
            ],
        ];

        foreach ($clients as $client) {
            $exists = OAuthClient::query()
                ->where('name', $client['name'])
                ->where('redirect', $client['redirect'])
                ->exists();

            if ($exists) {
                continue;
            }

            OAuthClient::forceCreate([
                'user_id' => null,
                'name' => $client['name'],
                'secret' => null,
                'provider' => null,
                'redirect' => $client['redirect'],
                'personal_access_client' => false,
                'password_client' => false,
                'revoked' => false,
                'status' => OAuthClient::STATUS_APPROVED,
                'approved_at' => now(),
                'registered_ip' => null,
            ]);
        }
    }
}
