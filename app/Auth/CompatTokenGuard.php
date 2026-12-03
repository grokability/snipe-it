<?php

namespace App\Auth;

use Exception;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Guards\TokenGuard;
use Laravel\Passport\Passport;

/**
 * Pre-upgrade PAT compat shim for the Passport v12 -> v13 UUID migration.
 */
class CompatTokenGuard extends TokenGuard
{
    protected function authenticateViaBearerToken(): ?Authenticatable
    {
        $psr = $this->getPsrRequestViaBearerToken();
        if ($psr === null) {
            return null;
        }

        $clientId = $psr->getAttribute('oauth_client_id');
        // ClientRepository::find wraps the lookup in once(), which
        // caches by call-site, not by argument. Within a single
        // request, that returns the first-seen client regardless of
        // the id. Hit the model directly here so the fallback below
        // actually fires when the aud is stale.
        $client = Passport::client()->newQuery()->find($clientId);
        $client = ($client && ! $client->revoked) ? $client : null;

        if ($client === null) {
            $jti = $psr->getAttribute('oauth_access_token_id');
            $resolvedClientId = DB::table('oauth_access_tokens')
                ->where('id', $jti)
                ->where('revoked', false)
                ->value('client_id');

            if ($resolvedClientId !== null) {
                $client = Passport::client()->newQuery()->find($resolvedClientId);
                $client = ($client && ! $client->revoked) ? $client : null;
                // Rewrite the client id on the PSR request so the
                // AccessToken built below carries the resolved id,
                // not the stale pre-migration one from `aud`. Also
                // update the local $clientId so the client_credentials
                // guard below compares against the resolved UUID, not
                // the stale bigint from `aud`. Without this, any PAT
                // whose sub string-equals its stale aud (the user id
                // of the token's owner happens to match the integer
                // id the personal_access_client row carried before
                // the UUID migration) trips the sub-equals-aud guard
                // and 401s even though it is a valid personal_access
                // grant.
                $psr = $psr->withAttribute('oauth_client_id', $resolvedClientId);
                $clientId = $resolvedClientId;
            }
        }

        if (! $client ||
            ($client->provider &&
             $client->provider !== $this->provider->getProviderName())) {
            return null;
        }

        $this->setClient($client);

        $oauthUserId = $psr->getAttribute('oauth_user_id');

        if (empty($oauthUserId) ||
            ($oauthUserId === $clientId && $client->hasGrantType('client_credentials'))) {
            return null;
        }

        try {
            $user = $this->provider->retrieveById($oauthUserId);
        } catch (Exception) {
            return null;
        }

        return $user?->withAccessToken(AccessToken::fromPsrRequest($psr));
    }
}
