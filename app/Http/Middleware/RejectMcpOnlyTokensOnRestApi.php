<?php

namespace App\Http\Middleware;

use App\Services\Network\PublicNetworkGuard;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Passport\AccessToken;
use Laravel\Passport\Contracts\ScopeAuthorizable;
use Laravel\Passport\Passport;
use Laravel\Passport\Token;
use Laravel\Passport\TransientToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stops OAuth tokens whose only scopes are mcp:* from being used as
 * full-power REST API credentials. Companion fix for the MCP consent
 * flow issue where a user approving "Authorize Claude" for mcp:use
 * would end up with a token that could also call every /api/v1/*
 * endpoint with their full permissions.
 *
 * Runs on the 'api' middleware group so any route Snipe-IT publishes
 * under /api is covered, not just /api/v1. Short-circuits for:
 *   - Unauthenticated requests (auth middleware already handles them)
 *   - OIDC-token requests (not Passport, no scope concept)
 *   - Personal access tokens (no scopes = full-power by design,
 *     identified by the issuing client, not by an empty scope list)
 *   - First-party OAuth clients whose redirect URIs match the trusted
 *     schemes / redirect-domain lists (the first-party mobile app ships
 *     under com.grokability.snipeitmobile and does empty-scope
 *     authorization_code, which this gate would otherwise refuse)
 *   - Tokens that carry any non-mcp:* scope (hybrid tokens stay usable
 *     against the scopes they legitimately hold)
 */
class RejectMcpOnlyTokensOnRestApi
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        if ($user === null) {
            return $next($request);
        }

        // Passport 13's bearer guard attaches an AccessToken value object
        // built from the PSR-7 request. Earlier versions and Passport::actingAs
        // with a Token model may still attach the eloquent Token. Accept the
        // shared ScopeAuthorizable contract so we're not tied to either.
        $token = $user->token();
        if (! $token instanceof ScopeAuthorizable) {
            // Not a Passport-issued token (OIDC bearer, etc.).
            // Nothing to scope-check here.
            return $next($request);
        }

        if ($token instanceof TransientToken) {
            // Session-bound token from the `snipeit_passport_token`
            // cookie. The caller is a web-authenticated user and the
            // controller-level permission checks already authorize the
            // request. This middleware exists to keep OAuth-flow tokens
            // off the REST API, not to second-guess session calls.
            return $next($request);
        }

        $scopes = $token instanceof AccessToken
            ? ($token->oauth_scopes ?? [])
            : ($token->scopes ?? []);

        if (! is_array($scopes) || $scopes === []) {
            // Empty scopes arrive from three places.
            // PATs carry no scopes by design and are the regular
            // REST credential. First-party OAuth clients (mobile
            // app, admin-added trusted schemes / domains) do
            // authorization_code with no scope parameter and are
            // also legitimate REST credentials. Everything else
            // with empty scopes is a self-provisioned OAuth client
            // trying to bypass the self.api permission fence.
            return $this->isPersonalAccessToken($token) || $this->isFirstPartyClient($token)
                ? $next($request)
                : $this->reject();
        }

        $onlyMcp = true;
        foreach ($scopes as $scope) {
            if (! is_string($scope) || ! str_starts_with($scope, 'mcp:')) {
                $onlyMcp = false;
                break;
            }
        }

        if (! $onlyMcp) {
            return $next($request);
        }

        return $this->reject();
    }

    private function isPersonalAccessToken(ScopeAuthorizable $token): bool
    {
        $client = $this->resolveClient($token);
        if ($client === null) {
            return false;
        }

        // Legacy schema stores the status explicitly. Trust it.
        if ((bool) $client->personal_access_client) {
            return true;
        }

        // Passport 13 schema (no personal_access_client column) uses
        // the grant_types column to express the client type. A
        // genuine personal access client lists exactly one grant:
        // `personal_access`. A client whose grant_types also include
        // authorization_code, password, or any other grant can issue
        // tokens through those flows, and those tokens are OAuth
        // tokens, not PATs. They must not inherit PAT-equivalent
        // REST access just because `personal_access` happens to
        // appear alongside the real grant. The exact-list check is
        // what distinguishes a dedicated PAC from a grant-mix client.
        $grantTypes = (array) $client->getAttribute('grant_types');

        return count($grantTypes) === 1 && reset($grantTypes) === 'personal_access';
    }

    /**
     * True when the issuing OAuth client is admin-provisioned (its
     * user_id column is set, which Passport populates from the
     * authenticated superuser who created it via the admin UI) AND it
     * has at least one non-loopback redirect URI matching the trusted
     * schemes or redirect-domain lists. Both halves are required.
     *
     * Checking the trusted redirect lists alone is insufficient. The
     * Dynamic Client Registration endpoint (POST /oauth/register,
     * unauthenticated) auto-approves any client whose redirect scheme
     * matches `config('mcp.custom_schemes')` (default:
     * `com.grokability.snipeitmobile`), so an attacker without
     * `self.api` could register a client with that scheme, mint an
     * empty-scope OAuth token through the authorize/token flow, and
     * reach every /api/v1/* endpoint with their own permissions. The
     * DCR path never sets user_id on the stored client, admin UI
     * client creation always does, so the user_id presence check
     * cleanly excludes DCR-registered clients regardless of whatever
     * redirect scheme they declared.
     *
     * Loopback redirects are deliberately ignored even if they appear
     * in the trusted lists. Their auto-approval at registration is a
     * dev convenience, not an admin-vetted trust decision.
     */
    private function isFirstPartyClient(ScopeAuthorizable $token): bool
    {
        $client = $this->resolveClient($token);
        if ($client === null) {
            return false;
        }

        // Admin-provisioning check. Passport's ClientRepository stores
        // the creating superuser's id on the row when an admin uses
        // the OAuth clients settings page. DCR clients come in via
        // `createAuthorizationCodeGrantClient` without a $user, so
        // their user_id stays null.
        if (($client->user_id ?? null) === null) {
            return false;
        }

        $redirects = (array) ($client->redirect_uris ?? []);
        if ($redirects === [] && is_string($client->redirect ?? null)) {
            $redirects = preg_split('/,\s*/', (string) $client->redirect, -1, PREG_SPLIT_NO_EMPTY);
        }

        $schemes = (array) config('mcp.custom_schemes', []);
        $domains = array_map(
            fn (string $d): string => Str::endsWith($d, '/') ? $d : $d.'/',
            (array) config('mcp.redirect_domains', []),
        );

        $guard = app(PublicNetworkGuard::class);

        foreach ($redirects as $uri) {
            if (! is_string($uri) || $uri === '') {
                continue;
            }
            $scheme = parse_url($uri, PHP_URL_SCHEME);
            $host = parse_url($uri, PHP_URL_HOST);
            if ($scheme === 'http' && is_string($host) && $guard->isLoopbackHost($host)) {
                continue;
            }
            if (is_string($scheme) && in_array($scheme, $schemes, true)) {
                return true;
            }
            foreach ($domains as $prefix) {
                if (Str::startsWith($uri, $prefix)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function resolveClient(ScopeAuthorizable $token): ?\Laravel\Passport\Client
    {
        $clientId = $token instanceof AccessToken
            ? ($token->oauth_client_id ?? null)
            : ($token->client_id ?? null);

        if ($clientId === null) {
            return null;
        }

        return Passport::client()->newQuery()->find($clientId);
    }

    private function reject(): Response
    {
        return response()->json([
            'status' => 'error',
            'messages' => trans('admin/settings/mcp.rest_api_rejects_mcp_only_token'),
            'payload' => null,
        ], 403);
    }
}
