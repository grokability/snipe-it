<?php

namespace Tests\Feature\Livewire;

use App\Livewire\OauthClients;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-ffwg-8qr8-q7v4. Withdrawing an
 * application under "Authorized Applications" only revoked the
 * access tokens, so the client could use its still-valid refresh
 * token to mint a new access token and keep calling the API. Fix
 * revokes the paired refresh tokens inside the same method.
 */
class OauthClientsRefreshTokenRevocationTest extends TestCase
{
    public function test_delete_authorized_application_revokes_the_paired_refresh_tokens(): void
    {
        $user = User::factory()->create();
        $client = Client::create([
            'user_id' => $user->id,
            'name' => 'Test App',
            'secret' => 'secret',
            'provider' => null,
            'redirect' => 'http://example.test/callback',
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => false,
        ]);

        $accessTokenId = 'access-'.uniqid();
        $refreshTokenId = 'refresh-'.uniqid();
        DB::table('oauth_access_tokens')->insert([
            'id' => $accessTokenId,
            'user_id' => $user->id,
            'client_id' => $client->id,
            'name' => null,
            'scopes' => '[]',
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
            'expires_at' => now()->addYears(20),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => $refreshTokenId,
            'access_token_id' => $accessTokenId,
            'revoked' => false,
            'expires_at' => now()->addYears(20),
        ]);

        $this->actingAs($user);

        Livewire::test(OauthClients::class, ['section' => 'authorized-applications'])
            ->call('deleteAuthorizedApplication', $client->id);

        $this->assertTrue(
            (bool) DB::table('oauth_access_tokens')->where('id', $accessTokenId)->value('revoked'),
            'Access token must be revoked.',
        );
        $this->assertTrue(
            (bool) DB::table('oauth_refresh_tokens')->where('id', $refreshTokenId)->value('revoked'),
            'Paired refresh token must also be revoked. If this fails, a withdrawn application can still mint new access tokens via refresh_token grant.',
        );
    }

    public function test_delete_authorized_application_leaves_other_users_tokens_untouched(): void
    {
        $victim = User::factory()->create();
        $actor = User::factory()->create();

        $client = Client::create([
            'user_id' => $victim->id,
            'name' => 'Victim App',
            'secret' => 'secret',
            'provider' => null,
            'redirect' => 'http://victim.test/callback',
            'personal_access_client' => false,
            'password_client' => false,
            'revoked' => false,
        ]);

        $victimAccessId = 'victim-access-'.uniqid();
        $victimRefreshId = 'victim-refresh-'.uniqid();
        DB::table('oauth_access_tokens')->insert([
            'id' => $victimAccessId,
            'user_id' => $victim->id,
            'client_id' => $client->id,
            'name' => null,
            'scopes' => '[]',
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
            'expires_at' => now()->addYears(20),
        ]);
        DB::table('oauth_refresh_tokens')->insert([
            'id' => $victimRefreshId,
            'access_token_id' => $victimAccessId,
            'revoked' => false,
            'expires_at' => now()->addYears(20),
        ]);

        $this->actingAs($actor);
        Livewire::test(OauthClients::class, ['section' => 'authorized-applications'])
            ->call('deleteAuthorizedApplication', $client->id);

        $this->assertFalse(
            (bool) DB::table('oauth_access_tokens')->where('id', $victimAccessId)->value('revoked'),
            'Non-superuser must not revoke another user access token for the same client.',
        );
        $this->assertFalse(
            (bool) DB::table('oauth_refresh_tokens')->where('id', $victimRefreshId)->value('revoked'),
            'Non-superuser must not revoke another user refresh token for the same client.',
        );
    }
}
