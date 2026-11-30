<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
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
            // Empty scopes arrive from two places.
            // PATs carry no scopes by design and are the regular
            // REST credential. Authorization-code tokens issued
            // with no scope parameter arrive with an empty list too
            // and are not REST credentials. The issuing client
            // tells them apart.
            return $this->isPersonalAccessToken($token)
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
        $clientId = $token instanceof AccessToken
            ? ($token->oauth_client_id ?? null)
            : ($token->client_id ?? null);

        if ($clientId === null) {
            return false;
        }

        $client = Passport::client()->newQuery()->find($clientId);

        return $client !== null && $client->personal_access_client;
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
