<?php

use App\Http\Middleware\CheckUserIsActivated;
use App\Http\Middleware\EnforceApiTwoFactorEnrollment;
use App\Http\Middleware\EnforceApiUserAgent;
use App\Http\Middleware\RejectMcpOnlyTokensOnRestApi;
use ArieTimmerman\Laravel\SCIMServer\RouteProvider as SCIMRouteProvider;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| SCIM Routes
|--------------------------------------------------------------------------
|
| These are the routes that we have to explicitly inject from the
| laravel-scim-server project, which gives Snipe-IT SCIM support
|
*/

SCIMRouteProvider::publicRoutes(); // Make sure to load public routes *FIRST*

// `routes/scim.php` is loaded *outside* the `api` middleware group, so
// the two token-scope guards that protect `/api/v1/*` are not applied
// here by default. Without them, a Passport token scoped only `mcp:*`
// (or an empty-scope loopback-client token) would authenticate as the
// owning User and reach every SCIM endpoint with the user's full
// permissions, including superuser provisioning. Same shape for a PAT
// owned by a superuser who has not completed 2FA enrollment under
// `two_factor_enabled=2` (required for all). Keep this middleware
// stack aligned with the `api` group's scope / 2FA gates.
Route::middleware([
    'auth:api',
    CheckUserIsActivated::class,
    EnforceApiTwoFactorEnrollment::class,
    RejectMcpOnlyTokensOnRestApi::class,
    EnforceApiUserAgent::class . ':allow_blank_user_agent',
    'api-throttle:api',
    'can:superuser',
])->group(function (): void {
    SCIMRouteProvider::routes(
        [
            /*
             * If we leave public_routes as 'true', the public routes will load *now* and
             * be jammed into the same middleware that these private routes are loaded
             * with. That's bad, because these routes are *supposed* to be public.
             *
             * We loaded them a few lines above, *first*, otherwise the various
             * fallback routes in the library defined within these *secured* routes
             * will "take over" the above routes - and then you will end up losing
             * like 4 hours of your life trying to figure out why the public routes
             * aren't quite working right. Ask me how I know (BMW, 3/19/2022)
             */
            'public_routes' => false,
        ]
    );

    SCIMRouteProvider::meRoutes();
}); // ->can('superuser');
