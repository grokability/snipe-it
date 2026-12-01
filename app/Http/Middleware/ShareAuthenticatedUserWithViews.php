<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\View;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shares the authenticated user with every view rendered by this request.
 * Replaces the (very) old version in App\Http\Controllers\Controller::__construct
 * that did the same thing, which quietly returned null when the base class resolved
 * during the router's gatherMiddleware pass, before session middleware had started.
 * Running the share from inside the web middleware pipeline guarantees the auth state
 * is populated first.
 *
 * View::share sets a default. Controllers that pass their own
 * `$user` per-view still override that default, so per-view
 * meanings are preserved.
 */
class ShareAuthenticatedUserWithViews
{
    public function handle(Request $request, Closure $next): Response
    {
        View::share('user', Auth::user());

        return $next($request);
    }
}
