<?php

namespace Tests\Feature\Settings;

use App\Models\Setting;
use App\Models\User;
use App\Providers\AuthServiceProvider;
use Carbon\CarbonImmutable;
use DateInterval;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class OauthTokenLifetimesTest extends TestCase
{
    protected function tearDown(): void
    {
        // Passport keeps the lifetimes in static properties, which would leak into other tests.
        Passport::$tokensExpireIn = null;
        Passport::$refreshTokensExpireIn = null;
        Passport::$personalAccessTokensExpireIn = null;

        parent::tearDown();
    }

    public function test_page_renders()
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->get(route('settings.oauth.index'))
            ->assertOk()
            ->assertSee('oauth_access_token_minutes', false)
            ->assertSee('oauth_refresh_token_days', false);
    }

    public function test_requires_permission()
    {
        $this->actingAs(User::factory()->create())
            ->post(route('settings.oauth.token_lifetimes.save'), ['oauth_access_token_minutes' => 60])
            ->assertForbidden();

        $this->assertNull(Setting::getSettings()->fresh()->oauth_access_token_minutes);
    }

    public function test_lifetimes_can_be_saved_and_emptied()
    {
        $superuser = User::factory()->superuser()->create();

        $this->actingAs($superuser)
            ->post(route('settings.oauth.token_lifetimes.save'), ['oauth_access_token_minutes' => 60, 'oauth_refresh_token_days' => 30])
            ->assertSessionHasNoErrors()
            ->assertRedirect();

        $this->assertEquals(60, Setting::getSettings()->fresh()->oauth_access_token_minutes);
        $this->assertEquals(30, Setting::getSettings()->fresh()->oauth_refresh_token_days);

        $this->actingAs($superuser)
            ->post(route('settings.oauth.token_lifetimes.save'), ['oauth_access_token_minutes' => '', 'oauth_refresh_token_days' => ''])
            ->assertSessionHasNoErrors();

        $this->assertNull(Setting::getSettings()->fresh()->oauth_access_token_minutes);
        $this->assertNull(Setting::getSettings()->fresh()->oauth_refresh_token_days);
    }

    public static function lifetimesAtTheLimits(): array
    {
        return [
            'shortest' => [10, 1],
            'longest' => [1440, 365],
            'access token only' => [60, ''],
        ];
    }

    #[DataProvider('lifetimesAtTheLimits')]
    public function test_lifetimes_at_the_limits_are_accepted($minutes, $days)
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.oauth.token_lifetimes.save'), ['oauth_access_token_minutes' => $minutes, 'oauth_refresh_token_days' => $days])
            ->assertSessionHasNoErrors();

        $this->assertEquals($minutes, Setting::getSettings()->fresh()->oauth_access_token_minutes);
        $this->assertEquals($days ?: null, Setting::getSettings()->fresh()->oauth_refresh_token_days);
    }

    public static function invalidLifetimes(): array
    {
        return [
            'access token too short' => [9, 30, 'oauth_access_token_minutes'],
            'access token too long' => [1441, 30, 'oauth_access_token_minutes'],
            'access token not a whole number' => ['10.5', 30, 'oauth_access_token_minutes'],
            'refresh token without access token' => ['', 30, 'oauth_access_token_minutes'],
            'refresh token too short' => [60, 0, 'oauth_refresh_token_days'],
            'refresh token too long' => [60, 366, 'oauth_refresh_token_days'],
        ];
    }

    #[DataProvider('invalidLifetimes')]
    public function test_invalid_lifetimes_are_refused($minutes, $days, string $field)
    {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('settings.oauth.token_lifetimes.save'), ['oauth_access_token_minutes' => $minutes, 'oauth_refresh_token_days' => $days])
            ->assertSessionHasErrors($field);

        $this->assertNull(Setting::getSettings()->fresh()->oauth_access_token_minutes);
        $this->assertNull(Setting::getSettings()->fresh()->oauth_refresh_token_days);
    }

    public function test_tokens_use_the_saved_lifetimes()
    {
        Setting::getSettings()->forceFill(['oauth_access_token_minutes' => 60, 'oauth_refresh_token_days' => 30])->save();

        (new AuthServiceProvider($this->app))->boot();

        $this->assertEquals(60, $this->minutesOf(Passport::tokensExpireIn()));
        $this->assertEquals(30 * 24 * 60, $this->minutesOf(Passport::refreshTokensExpireIn()));
    }

    public function test_personal_access_tokens_keep_the_config_lifetime()
    {
        Setting::getSettings()->forceFill(['oauth_access_token_minutes' => 60, 'oauth_refresh_token_days' => 30])->save();

        (new AuthServiceProvider($this->app))->boot();

        $this->assertEquals(config('passport.expiration_years'), Passport::personalAccessTokensExpireIn()->y);
    }

    public function test_tokens_use_the_config_lifetime_without_a_setting()
    {
        (new AuthServiceProvider($this->app))->boot();

        $this->assertEquals(config('passport.expiration_years'), Passport::tokensExpireIn()->y);
        $this->assertEquals(config('passport.expiration_years'), Passport::refreshTokensExpireIn()->y);
    }

    private function minutesOf(DateInterval $interval): int
    {
        $start = CarbonImmutable::parse('2026-01-01 00:00:00', 'UTC');

        return (int) $start->diffInMinutes($start->add($interval));
    }
}
