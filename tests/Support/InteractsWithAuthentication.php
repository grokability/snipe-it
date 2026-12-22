<?php

namespace Tests\Support;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Passport\Client;
use Laravel\Passport\Passport;

trait InteractsWithAuthentication
{
    protected function actingAsForApi(Authenticatable $user, array $scopes = [])
    {
        Passport::actingAs($user, $scopes, 'api', $this->resolvePersonalAccessClient());

        return $this;
    }

    private function resolvePersonalAccessClient(): Client
    {
        $existing = Passport::client()->newQuery()
            ->where('personal_access_client', true)
            ->first();

        if ($existing) {
            return $existing;
        }

        $id = (string) Str::uuid();
        DB::table('oauth_clients')->insert([
            'id' => $id,
            'user_id' => null,
            'name' => 'Test Personal Access Client',
            'secret' => 'secret',
            'redirect' => 'http://localhost/callback',
            'personal_access_client' => true,
            'password_client' => false,
            'revoked' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return Passport::client()->newQuery()->findOrFail($id);
    }
}
