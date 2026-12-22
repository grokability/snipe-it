<?php

namespace App\Http\Middleware;

use App\Exceptions\SetupStateUnknown;
use App\Models\Setting;
use Closure;
use Illuminate\Support\Facades\Log;

class CheckForSetup
{
    protected $except = [
        '_debugbar*',
        'health',
    ];

    public function handle($request, Closure $next, $guard = null)
    {

        /**
         * Skip this middleware for the debugbar and health check
         */
        if ($request->is($this->except)) {
            return $next($request);
        }

        try {
            $setupCompleted = Setting::setupCompleted();
        } catch (SetupStateUnknown $e) {
            // The database did not answer, so an installed instance cannot be told apart from a
            // fresh one. Fail closed for every route, setup* included: serving the setup wizard
            // here would let anyone create a superuser while the database restarts.
            Log::error($e->getMessage());

            return response(trans('general.maintenance_mode'), 503, ['Retry-After' => '10']);
        }

        if ($setupCompleted) {
            if ($request->is('setup*')) {
                return redirect(config('app.url'));
            } else {
                return $next($request);
            }
        } else {
            if (! ($request->is('setup*')) && ! ($request->is('.env'))) {
                return redirect(config('app.url').'/setup');
            }

            return $next($request);
        }
    }
}
