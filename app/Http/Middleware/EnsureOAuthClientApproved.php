<?php

namespace App\Http\Middleware;

use App\Models\OAuthClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Blocks OAuth authorize + token requests for clients that haven't
 * been approved by a superuser yet. Companion to the approval
 * workflow that marks newly-DCR-registered clients as pending when
 * their redirect URI isn't on the auto-approve list.
 *
 * Behavior per path:
 *   /oauth/authorize (GET or POST): renders an HTML page explaining
 *     the client is awaiting / was denied approval, so a phished
 *     end-user doesn't just see a blank 403.
 *   /oauth/token (POST): returns an OAuth-standard JSON
 *     error=unauthorized_client so compliant OAuth clients surface
 *     the specific failure instead of a generic 500.
 *
 * Attached to the web middleware group in bootstrap/app.php. Non-OAuth
 * routes pass through untouched (early-exit on path check).
 */
class EnsureOAuthClientApproved
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->isOAuthFlowRoute($request)) {
            return $next($request);
        }

        $hasClientHint = $request->filled('client_id') || $request->getUser() !== null;
        $clientId = $this->resolveClientId($request);

        if ($clientId === null) {
            // If the request sent nothing identifying, let Passport's
            // own validation surface the missing-parameter error. If
            // they did send something but it did not resolve to a
            // known value, deny so an unresolved identifier cannot
            // squeak through the gate.
            if (! $hasClientHint) {
                return $next($request);
            }

            return $this->denyResponse($request, null);
        }

        $client = OAuthClient::find($clientId);
        if ($client === null) {
            // The client identifier was well-formed but nothing matches.
            // Treat as denied rather than pass-through, so a normalization
            // mismatch between the gate and the grant does not let an
            // unknown client through.
            return $this->denyResponse($request, null);
        }
        if ($client->isApproved()) {
            return $next($request);
        }

        return $this->denyResponse($request, $client);
    }

    private function isOAuthFlowRoute(Request $request): bool
    {
        // decodedPath() applies urldecode, so percent-encoded forms of
        // the path segment (e.g. /o%61uth/token) match the same literal
        // as /oauth/token. The router does the same decode before
        // dispatching to Passport, so without this normalization the
        // gate and the grant evaluate different request identities.
        $path = trim($request->decodedPath(), '/');

        return str_starts_with($path, 'oauth/authorize')
            || $path === 'oauth/token';
    }

    /**
     * Pull client_id from whichever surface the current OAuth step
     * carries it on. Authorize uses the query string (GET) and form
     * body (POST). Token exchange uses form body and may fall back to
     * HTTP Basic (client_id in the username field) for confidential
     * clients.
     */
    private function resolveClientId(Request $request): ?string
    {
        $clientId = $request->input('client_id');
        if (is_string($clientId) && $clientId !== '') {
            return $clientId;
        }

        // Normalize Basic credentials so leading or trailing whitespace
        // on the username field cannot misalign the lookup with the
        // normalization Passport performs before validating the client.
        $basic = $request->getUser();
        if (is_string($basic)) {
            $basic = trim($basic);
            if ($basic !== '') {
                return $basic;
            }
        }

        return null;
    }

    private function denyResponse(Request $request, ?OAuthClient $client): Response
    {
        $isToken = trim($request->decodedPath(), '/') === 'oauth/token';
        $message = $client?->isRejected()
            ? trans('admin/settings/mcp.client_rejected_message')
            : trans('admin/settings/mcp.client_pending_message');

        if ($isToken || $request->expectsJson()) {
            return response()->json([
                'error' => 'unauthorized_client',
                'error_description' => $message,
            ], 403);
        }

        return response()->view('mcp.client-not-approved', [
            'client' => $client,
            'message' => $message,
        ], 403);
    }
}
