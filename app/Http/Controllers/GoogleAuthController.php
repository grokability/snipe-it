<?php

namespace App\Http\Controllers;

use App\Models\Setting;
use App\Services\Google\GoogleUserResolver;
use GuzzleHttp\Exception\ClientException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;

class GoogleAuthController extends Controller
{
    /**
     * We need this constructor so that we override the socialite expected config variables,
     * since we want to allow this to be changed via database fields
     */
    public function __construct()
    {
        $setting = Setting::getSettings();
        config(['services.google.redirect' => config('app.url').'/google/callback']);
        config(['services.google.client_id' => $setting->google_client_id]);
        config(['services.google.client_secret' => $setting->google_client_secret]);
    }

    public function redirectToGoogle()
    {
        if (! $this->googleLoginEnabled()) {
            return redirect()->route('login')
                ->withErrors(['username' => [trans('auth/general.google_login_failed')]]);
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(GoogleUserResolver $resolver): RedirectResponse
    {
        // Fail closed when the admin toggle is off. The login page
        // hides the button but the callback route stays live, so
        // leftover client credentials must not let the flow proceed.
        if (! $this->googleLoginEnabled()) {
            Log::debug('Google callback reached while google_login is disabled');

            return redirect()->route('login')
                ->withErrors(['username' => [trans('auth/general.google_login_failed')]]);
        }

        // Bail before Socialite hits the token endpoint when the callback
        // was reached without a fresh code: user hit Deny, browser back-button
        // replay, bookmarked callback URL, or Google returned an OAuth error.
        // Otherwise Socialite POSTs an empty code and gets a 400 that bubbles
        // as an unhandled ClientException 500.
        if (request()->has('error') || ! request()->has('code')) {
            Log::debug('Google callback hit without a code (error='.request('error', 'none').')');

            return redirect()->route('login')
                ->withErrors(['username' => [trans('auth/general.google_login_failed')]]);
        }

        try {
            $socialUser = Socialite::driver('google')->user();
        } catch (InvalidStateException|ClientException $exception) {
            Log::debug('Google callback error: '.$exception->getMessage());

            return redirect()->route('login')
                ->withErrors(['username' => [trans('auth/general.google_login_failed')]]);
        }

        $user = $resolver->resolve($socialUser);

        if ($user === null) {
            return redirect()->route('login')
                ->withErrors(['username' => [trans('auth/general.google_login_failed')]]);
        }

        if (! $user->activated) {
            Log::debug('Google user is deactivated in Snipe-IT', ['username' => $user->username]);

            return redirect()->route('login')
                ->withErrors(['username' => [trans('auth/message.account_not_activated')]]);
        }

        $user->avatar = $socialUser->avatar;
        $user->last_login = \Carbon::now();
        $user->save();

        Auth::login($user, true);

        return redirect()->route('home');
    }

    protected function googleLoginEnabled(): bool
    {
        $setting = Setting::getSettings();

        return (bool) $setting->google_login
            && ! empty($setting->google_client_id)
            && ! empty($setting->google_client_secret);
    }
}
