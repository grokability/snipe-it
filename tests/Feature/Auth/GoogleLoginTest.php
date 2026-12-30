<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use GuzzleHttp\Exception\ClientException;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Auth;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GoogleLoginTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->settings->enableGoogleLogin();
    }

    /**
     * Build a Socialite user mock with a stable `sub` and a verified
     * email, which is the normal shape Google returns for a legitimate
     * login.
     */
    private function mockSocialiteUser(string $email, string $sub = 'sub-victim-001', bool $emailVerified = true, string $avatar = 'https://example.test/a.png'): SocialiteUser
    {
        $socialUser = Mockery::mock(SocialiteUser::class);
        $socialUser->shouldReceive('getEmail')->andReturn($email);
        $socialUser->shouldReceive('getId')->andReturn($sub);
        $socialUser->shouldReceive('getRaw')->andReturn([
            'sub' => $sub,
            'email' => $email,
            'email_verified' => $emailVerified,
        ]);
        $socialUser->avatar = $avatar;

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andReturn($socialUser);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        return $socialUser;
    }

    #[Test]
    public function successful_google_callback_updates_the_last_login_timestamp(): void
    {
        $user = User::factory()->create([
            'username' => 'me@example.org',
            'last_login' => null,
        ]);

        $this->mockSocialiteUser('me@example.org');

        $this->get(route('google.callback', ['code' => 'google-oauth-code']))
            ->assertRedirect(route('home'));

        $this->assertNotNull($user->fresh()->last_login, 'last_login must be stamped after a successful Google callback.');
        $this->assertTrue(Auth::check(), 'User must be authenticated after a successful Google callback.');
    }

    #[Test]
    public function successful_fallback_pins_the_google_subject_on_the_user(): void
    {
        // First-time Google sign-in for a user whose google_subject
        // hasn't been pinned yet. After the callback, the subject must
        // be recorded so subsequent sign-ins use the subject path.
        $user = User::factory()->create([
            'username' => 'me@example.org',
            'google_subject' => null,
        ]);

        $this->mockSocialiteUser('me@example.org', 'sub-pinned-001');

        $this->get(route('google.callback', ['code' => 'google-oauth-code']))
            ->assertRedirect(route('home'));

        $this->assertSame('sub-pinned-001', $user->fresh()->google_subject);
    }

    #[Test]
    public function long_google_avatar_url_is_stored_intact(): void
    {
        // Regression test for issue #19620. Google Workspace avatar URLs
        // like `https://lh3.googleusercontent.com/a-/ALV-Uj...` routinely
        // run 260+ characters. The users.avatar column was previously
        // varchar(191), so MySQL in non-strict mode silently truncated
        // the stored URL, leaving a malformed token that 400s on fetch
        // and renders as a broken image.
        $user = User::factory()->create(['username' => 'me@example.org']);

        $longUrl = 'https://lh3.googleusercontent.com/a-/'.str_repeat('ALV-Uj0123456789', 15).'=s96-c';
        $this->assertGreaterThan(191, strlen($longUrl));

        $this->mockSocialiteUser('me@example.org', 'sub-victim-001', true, $longUrl);

        $this->get(route('google.callback', ['code' => 'google-oauth-code']));

        $this->assertSame($longUrl, $user->fresh()->avatar);
    }

    #[Test]
    public function callback_without_code_redirects_to_login_without_hitting_google(): void
    {
        // Satisfies Setting::setupCompleted() so CheckForSetup lets the request through.
        User::factory()->create();
        Socialite::shouldReceive('driver')->never();

        $this->get(route('google.callback'))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_with_error_param_redirects_to_login_without_hitting_google(): void
    {
        User::factory()->create();
        Socialite::shouldReceive('driver')->never();

        $this->get(route('google.callback', ['error' => 'access_denied']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_client_exception_from_token_endpoint_redirects_to_login(): void
    {
        User::factory()->create();

        $clientException = new ClientException(
            'Client error: 400 Bad Request',
            new Request('POST', 'https://www.googleapis.com/oauth2/v4/token'),
            new Response(400),
        );

        $driver = Mockery::mock();
        $driver->shouldReceive('user')->andThrow($clientException);
        Socialite::shouldReceive('driver')->with('google')->andReturn($driver);

        $this->get(route('google.callback', ['code' => 'stale-or-reused']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_rejects_when_google_login_is_disabled_in_settings(): void
    {
        // Admin toggled Google login off but left the client id and
        // secret in place. The login page hides the button, but the
        // callback route still processes requests. The controller must
        // fail closed.
        $this->settings->disableGoogleLogin();
        User::factory()->create(['username' => 'me@example.org']);
        Socialite::shouldReceive('driver')->never();

        $this->get(route('google.callback', ['code' => 'google-oauth-code']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_rejects_when_google_email_is_not_verified(): void
    {
        // Core defense. A user whose google_subject is not yet pinned
        // can only match via the email fallback, and the fallback must
        // only accept verified emails. An attacker who somehow got a
        // Google payload asserting a victim's address with
        // email_verified=false must not be logged in.
        User::factory()->create([
            'username' => 'me@example.org',
            'google_subject' => null,
        ]);

        $this->mockSocialiteUser('me@example.org', 'sub-attacker-001', emailVerified: false);

        $this->get(route('google.callback', ['code' => 'google-oauth-code']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_rejects_when_pinned_user_sees_a_different_google_subject(): void
    {
        // Dangling-domain scenario. Victim has previously signed in via
        // Google and their google_subject is pinned. Attacker later
        // registers the victim's lapsed domain, legitimately verifies
        // the mailbox under the attacker's own Google tenant, and
        // triggers the callback. Google asserts email_verified=true
        // and the victim's address, but the attacker's `sub` differs.
        // The controller must refuse the login.
        User::factory()->create([
            'username' => 'me@example.org',
            'google_subject' => 'sub-victim-001',
        ]);

        // Attacker-controlled Google account, same email, DIFFERENT sub.
        $this->mockSocialiteUser('me@example.org', 'sub-attacker-NEW-001');

        $this->get(route('google.callback', ['code' => 'google-oauth-code']))
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('username');

        $this->assertFalse(Auth::check());
    }

    #[Test]
    public function callback_logs_in_pinned_user_on_matching_subject(): void
    {
        // Normal path once pinning is in place. The subject match
        // bypasses the email fallback and the user is logged in.
        $user = User::factory()->create([
            'username' => 'me@example.org',
            'google_subject' => 'sub-pinned-001',
        ]);

        $this->mockSocialiteUser('me@example.org', 'sub-pinned-001');

        $this->get(route('google.callback', ['code' => 'google-oauth-code']))
            ->assertRedirect(route('home'));

        $this->assertTrue(Auth::check());
        $this->assertSame($user->id, Auth::id());
    }
}
