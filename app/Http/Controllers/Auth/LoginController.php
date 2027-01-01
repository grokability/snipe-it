<?php

namespace App\Http\Controllers\Auth;

use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Models\Ldap;
use App\Models\Setting;
use App\Models\User;
use App\Services\Saml;
use App\Services\Saml\SamlNonceStore;
use Com\Tecnick\Barcode\Barcode;
use Exception;
use Google2FA;
use Illuminate\Foundation\Auth\ThrottlesLogins;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Redirect;

/**
 * This controller handles authentication for the user, including local
 * database users and LDAP users.
 *
 * @author [A. Gianotto] [<snipe@snipe.net>]
 *
 * @version    v1.0
 */
class LoginController extends Controller
{
    use ThrottlesLogins;

    // This tells the auth controller to use username instead of email address
    protected $username = 'username';

    /**
     * Where to redirect users after login / registration.
     *
     * @var string
     */
    protected $redirectTo = '/';

    /**
     * @var Saml
     */
    protected $saml;

    /**
     * Create a new authentication controller instance.
     *
     *
     * @return void
     */
    public function __construct(Saml $saml)
    {
        $this->middleware('guest', ['except' => ['logout', 'postTwoFactorAuth', 'getTwoFactorAuth', 'getTwoFactorEnroll']]);

        // backUrl feeds redirectTo(), which Laravel hands to the
        // post-login Redirector without host validation. URL::previous()
        // is Referer-derived and login endpoints are often the loosest
        // on CSRF, so sanitize before storing. If the referrer isn't
        // safe we leave backUrl unset and redirectTo() falls back to
        // $this->redirectTo.
        if ($safeReferer = Helper::sameOriginUrl(\URL::previous())) {
            Session::put('backUrl', $safeReferer);
        }

        $this->saml = $saml;
    }

    public function showLoginForm(Request $request)
    {
        $this->loginViaRemoteUser($request);
        $this->loginViaSaml($request);
        if (Auth::check()) {
            return Helper::safeIntended('/');
        }

        if (! $request->session()->has('loggedout')) {
            // If the environment is set to ALWAYS require SAML, go straight to the SAML route.
            // We don't need to check other settings, as this should override those.
            if (config('app.require_saml')) {
                return redirect()->route('saml.login');
            }

            if ($this->saml->isEnabled() && Setting::getSettings()->saml_forcelogin == '1' && ! ($request->has('nosaml') || $request->session()->has('error'))) {
                return redirect()->route('saml.login');
            }
        }

        if (Setting::getSettings()->login_common_disabled == '1') {
            return view('errors.403');
        }

        return view('auth.login');
    }

    /**
     * Log in a user by SAML
     *
     * @author Johnson Yi <jyi.dev@outlook.com>
     *
     * @since 5.0.0
     *
     * @return User
     *
     * @throws \Exception
     */
    private function loginViaSaml(Request $request)
    {
        $saml = $this->saml;
        $samlData = $request->session()->get('saml_login');

        if ($saml->isEnabled() && ! empty($samlData)) {

            try {

                // Reject assertions that arrive without the fields the
                // replay-protection relies on. 
                if (empty($samlData['nonce']) || empty($samlData['assertionNotOnOrAfter'])) {
                    abort(400, 'SAML assertion missing required nonce or expiration');
                }

                $notValidAfter = new \Carbon\Carbon($samlData['assertionNotOnOrAfter']);
                if (\Carbon::now()->greaterThanOrEqualTo($notValidAfter)) {
                    abort(400, 'Expired SAML Assertion');
                }
                if (!app(SamlNonceStore::class)->recordAsUsed($samlData['nonce'], $notValidAfter)) {
                    abort(400, 'Assertion has already been used.');
                }
                // Look up (or auto-create) the user only once the assertion is known fresh and unused.
                $user = $saml->samlLogin($samlData);
                if (! is_null($user)) {
                    Auth::login($user);
                } else {
                    $username = $saml->getUsername();
                    Log::debug("SAML user '$username' could not be found in database.");
                    $request->session()->flash('error', trans('auth/message.signin.error'));
                    $saml->clearData();
                }

                if ($user = auth()->user()) {
                    $user->last_login = \Carbon::now();
                    $user->saveQuietly();
                }

            } catch (\Exception $e) {
                Log::debug('There was an error authenticating the SAML user: '.$e->getMessage());
                throw $e;
            }

            // Fallthrough with better logging
        } else {

            // Better logging
            if (empty($samlData)) {
                Log::debug('SAML page requested, but samlData seems empty.');
            }
        }

    }

    /**
     * Log in a user by LDAP
     *
     * @author Wes Hulette <jwhulette@gmail.com>
     *
     * @since 5.0.0
     *
     * @throws \Exception
     */
    private function loginViaLdap(Request $request): User
    {
        Log::debug('Binding user to LDAP.');
        $ldap_user = Ldap::findAndBindUserLdap($request->input('username'), $request->input('password'));
        if (! $ldap_user) {
            Log::debug('LDAP user '.$request->input('username').' not found in LDAP or could not bind');
            throw new \Exception('Could not find user in LDAP directory');
        } else {
            Log::debug('LDAP user '.$request->input('username').' successfully bound to LDAP');
        }

        // Check if the user already exists in the database and was imported via LDAP
        $user = User::where('username', '=', $request->input('username'))->whereNull('deleted_at')->where('ldap_import', '=', 1)->where('activated', '=', '1')->first(); // FIXME - if we get more than one we should fail. and we sure about this ldap_import thing?
        $user = User::verifyExactUsernameMatch($user, (string) $request->input('username'));
        Log::debug('Local auth lookup complete');

        // The user does not exist in the database. Try to get them from LDAP.
        // If user does not exist and authenticates successfully with LDAP we
        // will create it on the fly and sign in with default permissions
        if (! $user) {
            Log::debug('Local user '.$request->input('username').' does not exist');
            Log::debug('Creating local user '.$request->input('username'));

            if ($user = Ldap::createUserFromLdap($ldap_user, $request->input('password'))) {
                Log::debug('Local user created.');
            } else {
                Log::debug('Could not create local user.');
                throw new \Exception('Could not create local user');
            }
            // If the user exists and they were imported from LDAP already
        } else {
            Log::debug('Local user '.$request->input('username').' exists in database. Updating existing user against LDAP.');

            $ldap_attr = Ldap::parseAndMapLdapAttributes($ldap_user);
            $settings = Setting::getSettings();

            $user->password = $user->noPassword();
            if ($settings->ldap_pw_sync == '1') {
                $user->password = bcrypt($request->input('password'));
            }

            $user->last_login = \Carbon::now();

            // Refresh every mapped field from the LDAP payload. Shared
            // with Ldap::createUserFromLdap so the field list lives in
            // one place. Bulk sync via snipe-it:ldap-sync remains the
            // canonical path for the fields that need a re-bind
            // (manager, active_flag, etc.).
            Ldap::applyLdapAttributesToUser($user, $ldap_attr);

            $user->saveQuietly();
            Ldap::applyLdapCompanyToUser($user, $ldap_attr);
        } // End if(!user)

        return $user;
    }

    private function loginViaRemoteUser(Request $request)
    {
        $header_name = Setting::getSettings()->login_remote_user_header_name ?: 'REMOTE_USER';

        // Defensive runtime guard against HTTP_-prefixed server variable
        // names, which PHP populates directly from inbound request headers.
        // Honoring one would let any unauthenticated caller spoof the
        // header and get logged in as any active user (pre-auth takeover).
        // Settings-side validation blocks this at save time now, but a
        // pre-fix install may already have an HTTP_-prefixed value
        // persisted, so refuse to use it at runtime regardless. Reported
        // by Brayden Arnold. See advisory for details.
        if (preg_match('/^HTTP_/i', $header_name)) {
            Log::warning(sprintf(
                'Refusing to honor HTTP_-prefixed login_remote_user_header_name "%s". '.
                'PHP populates $_SERVER[HTTP_*] from inbound request headers, so this value '.
                'would allow any client to forge the auth header. Change the setting to '.
                'REMOTE_USER (default) or to a server variable your upstream sets from a '.
                'vetted source.',
                $header_name,
            ));

            return;
        }

        $remote_user = $request->server($header_name);
        if (! isset($remote_user)) {
            $remote_user = $request->server('REDIRECT_'.$header_name);
        }
        if (Setting::getSettings()->login_remote_user_enabled == '1' && isset($remote_user) && ! empty($remote_user)) {
            Log::debug("Authenticating via HTTP header $header_name.");

            // Strip only prefixes that sit at the START of REMOTE_USER.
            // The pre-fix code used strpos(), which matched anywhere in
            // the string, so a crafted value like
            // `mallory accounts.google.com:admin` or `x\admin` could
            // impersonate any active user including a superuser.
            //
            // Admins running Snipe-IT behind IIS or a Kerberos frontend should
            // strip the domain prefix in the webserver layer before
            // passing REMOTE_USER through.
            $strip_prefixes = [
                // Google Cloud IAP
                // https://cloud.google.com/iap/docs/identity-howto
                'accounts.google.com:',
            ];

            foreach ($strip_prefixes as $needle) {
                if (str_starts_with($remote_user, $needle)) {
                    $remote_user = substr($remote_user, strlen($needle));
                    break;
                }
            }

            try {
                $user = User::where('username', '=', $remote_user)->whereNull('deleted_at')->where('activated', '=', '1')->first();
                $user = User::verifyExactUsernameMatch($user, (string) $remote_user);
                Log::debug('Remote user auth lookup complete');

                if (! is_null($user)) {
                    Auth::login($user, $request->input('remember'));
                }
            } catch (Exception $e) {
                Log::debug('There was an error authenticating the Remote user: '.$e->getMessage());
            }
        }
    }

    /**
     * Account sign in form processing.
     *
     * @return RedirectResponse
     */
    public function login(Request $request)
    {

        // If the environment is set to ALWAYS require SAML, return access denied
        if (config('app.require_saml')) {
            Log::debug('require SAML is enabled in the .env - return a 403');

            return view('errors.403');
        }

        if (Setting::getSettings()->login_common_disabled == '1') {
            Log::debug('login_common_disabled is set to 1 - return a 403');

            return view('errors.403');
        }

        $validator = $this->validator($request->all());

        if ($validator->fails()) {
            return redirect()->to(Helper::sameOriginUrl(url()->previous()) ?? route('login'))
                ->withInput()->withErrors($validator);
        }

        // Read the local login-form throttle ceiling and lockout window
        // from config. decayMinutes gets the raw seconds value divided
        // by 60 so LOGIN_LOCKOUT_DURATION stays in seconds for admins
        // while Laravel's ThrottlesLogins trait sees minutes.
        $this->maxAttempts = config('auth.login_throttle.max_attempts');
        $this->decayMinutes = config('auth.login_throttle.lockout_duration') / 60;

        if ($lockedOut = $this->hasTooManyLoginAttempts($request)) {
            $this->fireLockoutEvent($request);

            return $this->sendLockoutResponse($request);
        }

        $user = null;

        // Should we even check for LDAP users? Skip LDAP entirely when
        // the app is in demo mode. The LDAP wizard's
        // demo seed points at Forumsys as a reference config for
        // visitors to click through, we don't want the login form to
        // actually try to bind against it on every demo sign-in.
        if (Setting::getSettings()->ldap_enabled && ! config('app.lock_passwords')) { // avoid hitting the $this->ldap
            Log::debug('LDAP is enabled.');
            try {
                Log::debug('Attempting to log user in by LDAP authentication.');
                $user = $this->loginViaLdap($request);
                Auth::login($user, $request->input('remember'));

                // If the user was unable to login via LDAP, log the error and let them fall through to
                // local authentication.
            } catch (\Exception $e) {
                Log::debug('There was an error authenticating the LDAP user: '.$e->getMessage());
            }
        }

        // If the user wasn't authenticated via LDAP, skip to local auth
        if (! $user) {
            Log::debug('Authenticating user against database.');
            // Try to log the user in
            if (! Auth::attempt(['username' => $request->input('username'), 'password' => $request->input('password'), 'activated' => 1], $request->input('remember'))) {
                if (! $lockedOut) {
                    $this->incrementLoginAttempts($request);
                }

                Log::debug('Local authentication failed.');

                // Same open-redirect guard as the validation-failure
                // path above. See comment there.
                return redirect()->to(Helper::sameOriginUrl(url()->previous()) ?? route('login'))
                    ->withInput()->with('error', trans('auth/message.account_not_found'));
            } else {
                $this->clearLoginAttempts($request);
            }
        }

        if ($user = auth()->user()) {
            $user->last_login = \Carbon::now();
            $user->activated = 1;
            $user->saveQuietly();
        }

        // Redirect to the users page
        return Helper::safeIntended()->with('success', trans('auth/message.signin.success'));
    }

    /**
     * Two factor enrollment page
     *
     * @return RedirectResponse
     */
    public function getTwoFactorEnroll()
    {

        // Make sure the user is logged in
        if (! Auth::check()) {
            return redirect()->route('login')->with('error', trans('auth/general.login_prompt'));
        }

        $settings = Setting::getSettings();
        $user = auth()->user();

        // We wouldn't normally see this page if 2FA isn't enforced via the
        // \App\Http\Middleware\CheckForTwoFactor middleware AND if a device isn't enrolled,
        // but let's check anyway in case there's a browser history or back button thing.
        // While you can access this page directly, enrolling a device when 2FA isn't enforced
        // won't cause any harm.

        if (($user->two_factor_secret != '') && ($user->two_factor_enrolled == 1)) {
            return redirect()->route('two-factor')->with('error', trans('auth/message.two_factor.already_enrolled'));
        }

        $secret = Google2FA::generateSecretKey();
        $user->two_factor_secret = $secret;

        $barcode = new Barcode;
        $barcode_obj =
            $barcode->getBarcodeObj(
                'QRCODE',
                sprintf(
                    'otpauth://totp/%s:%s?secret=%s&issuer=Snipe-IT&period=30',
                    urlencode($settings->site_name),
                    urlencode($user->username),
                    urlencode($secret)
                ),
                300,
                300,
                'black',
                [-2, -2, -2, -2]
            );

        $user->saveQuietly(); // make sure to save *AFTER* displaying the barcode, or else we might save a two_factor_secret that we never actually displayed to the user if the barcode fails

        return view('auth.two_factor_enroll')->with('barcode_obj', $barcode_obj);
    }

    /**
     * Two factor code form page
     *
     * @return RedirectResponse
     */
    public function getTwoFactorAuth()
    {
        // Check that the user is logged in
        if (! Auth::check()) {
            return redirect()->route('login')->with('error', trans('auth/general.login_prompt'));
        }

        $user = auth()->user();

        // Check whether there is a device enrolled.
        // This *should* be handled via the \App\Http\Middleware\CheckForTwoFactor middleware
        // but we're just making sure (in case someone edited the database directly, etc)
        if (($user->two_factor_secret == '') || ($user->two_factor_enrolled != 1)) {
            return redirect()->route('two-factor-enroll');
        }

        return view('auth.two_factor');
    }

    /**
     * Two factor code submission
     *
     *
     * @return RedirectResponse
     */
    public function postTwoFactorAuth(Request $request)
    {
        if (! Auth::check()) {
            return redirect()->route('login')->with('error', trans('auth/general.login_prompt'));
        }

        if (! $request->filled('two_factor_secret')) {
            return redirect()->route('two-factor')->with('error', trans('auth/message.two_factor.code_required'));
        }

        $user = auth()->user();

        // Short-circuit if the stored secret is missing or too short to
        // be a valid base32 TOTP seed. We cannot gate on two_factor_enrolled
        // here because the first-time enrollment confirmation POSTs through this method
        // too, with enrolled still at 0.
        if (strlen((string) $user->two_factor_secret) < 16) {
            \Log::debug('two_factor_secret is too short to be valid, redirecting to enrollment page');

            return redirect()->route('two-factor-enroll');
        }

        $secret = $request->input('two_factor_secret');

        if (Google2FA::verifyKey($user->two_factor_secret, $secret)) {
            $user->two_factor_enrolled = 1;
            $user->last_login = \Carbon::now();
            $user->saveQuietly();
            $request->session()->put('2fa_authed', $user->id);

            return Helper::safeIntended()->with('success', trans('auth/message.signin.success'));
        }

        return redirect()->route('two-factor')->with('error', trans('auth/message.two_factor.invalid_code'));
    }

    /**
     * Logout page.
     *
     * @return RedirectResponse
     */
    public function logout(Request $request)
    {
        // Logout is only allowed with a http POST but we need to allow GET for SAML SLO
        $settings = Setting::getSettings();
        $saml = $this->saml;
        $samlLogout = $request->session()->get('saml_logout');
        $sloRedirectUrl = null;
        $sloRequestUrl = null;

        // Only allow GET if we are doing SAML SLO otherwise abort with 405
        if ($request->isMethod('GET') && ! $samlLogout) {
            abort(405);
        }

        if ($saml->isEnabled()) {
            // Saml is built before StartSession runs, so re-read the session data here
            $saml->loadDataFromSession();
            $auth = $saml->getAuth();
            // SamlController::sls sanitizes the SLO
            // RelayState through sameOriginUrl at write time, but any
            // future writer that skips that gate (or any parser-
            // differential bypass of sameOriginUrl at write time) would
            // leave the away() emission below unprotected. Re-check at
            // read time so the Location header never carries an off-
            // origin URL that reached session('saml_slo_redirect_url').
            //
            // Exception!! when the IdP initiated the SLO, the stored URL
            // is the configured IdP SLO response endpoint (admin-trusted
            // and by design off-origin to Snipe-IT). Running it through
            // sameOriginUrl nulls it out, leaves $sloRedirectUrl empty,
            // and trips the "initiate a new SLO" branch below instead
            // of completing the one in flight from the IdP.
            // The write side validated host + scheme against
            // the configured IdP URL, so honor that decision here.
            $rawSloRedirectUrl = $request->session()->get('saml_slo_redirect_url');
            $sloRedirectUrl = $request->session()->get('saml_slo_idp_initiated')
                ? $rawSloRedirectUrl
                : Helper::sameOriginUrl($rawSloRedirectUrl);

            if (! empty($auth->getSLOurl()) && $settings->saml_slo == '1' && $saml->isAuthenticated() && empty($sloRedirectUrl)) {
                $sloRequestUrl = $auth->logout(null, [], $saml->getNameId(), $saml->getSessionIndex(), true, $saml->getNameIdFormat(), $saml->getNameIdNameQualifier(), $saml->getNameIdSPNameQualifier());
            }

            $saml->clearData();
        }

        if (! empty($sloRequestUrl)) {
            return redirect()->away($sloRequestUrl);
        }

        $request->session()->regenerate(true);
        $request->session()->forget('2fa_authed');

        if ($request->session()->has('password_hash_'.Auth::getDefaultDriver())) {
            $request->session()->remove('password_hash_'.Auth::getDefaultDriver());
        }

        Auth::logout();

        if (! empty($sloRedirectUrl)) {
            return redirect()->away($sloRedirectUrl);
        }

        $customLogoutUrl = $settings->login_remote_user_custom_logout_url;
        if ($settings->login_remote_user_enabled == '1' && $customLogoutUrl != '') {
            return redirect()->away($customLogoutUrl);
        }

        return redirect()->route('login')->with(['success' => trans('auth/message.logout.success'), 'loggedout' => true]);
    }

    /**
     * Get a validator for an incoming registration request.
     *
     * @return \Illuminate\Contracts\Validation\Validator
     */
    protected function validator(array $data)
    {
        return Validator::make($data, [
            'username' => 'required|not_array',
            'password' => 'required|not_array',
        ]);
    }

    public function username()
    {
        return 'username';
    }

    public function legacyAuthRedirect()
    {
        return redirect()->route('login');
    }

    public function redirectTo()
    {
        return Helper::sameOriginUrl(Session::get('backUrl')) ?? $this->redirectTo;
    }
}
