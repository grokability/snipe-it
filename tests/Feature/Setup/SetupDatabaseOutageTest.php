<?php

namespace Tests\Feature\Setup;

use App\Exceptions\SetupStateUnknown;
use App\Http\Middleware\CheckForSetup;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;
use Tests\TestCase;

/**
 * A database that is restarting must not look like a fresh install: the setup
 * wizard would then create a superuser for anyone who asks.
 */
class SetupDatabaseOutageTest extends TestCase
{
    private bool $outageHookRegistered = false;

    private ?string $failingQueries = null;

    /**
     * Make queries fail the way a stopped or restarting MySQL/MariaDB server does.
     * Only queries containing $containing fail ('' = every query, null = none).
     */
    private function failQueries(?string $containing = ''): void
    {
        if (! $this->outageHookRegistered) {
            DB::connection()->beforeExecuting(function (string $query) {
                if ($this->failingQueries !== null && str_contains($query, $this->failingQueries)) {
                    throw new PDOException('SQLSTATE[HY000] [2002] Connection refused');
                }
            });
            $this->outageHookRegistered = true;
        }

        $this->failingQueries = $containing;
    }

    protected function tearDown(): void
    {
        $this->failingQueries = null;

        parent::tearDown();
    }

    private function firstAdminPayload(): array
    {
        return [
            'site_name' => 'pwned',
            'first_name' => 'Setup',
            'last_name' => 'Attacker',
            'username' => 'setup-attacker',
            'email' => 'setup-attacker@example.org',
            'password' => 'Attacker-Pass-1234',
            'password_confirmation' => 'Attacker-Pass-1234',
        ];
    }

    public function test_setup_is_not_complete_without_users()
    {
        $this->assertDatabaseEmpty('users');

        $this->assertFalse(Setting::setupCompleted());
    }

    public function test_setup_is_complete_with_a_user_and_settings()
    {
        User::factory()->superuser()->create();

        $this->assertTrue(Setting::setupCompleted());
    }

    public function test_setup_is_not_complete_when_the_tables_do_not_exist()
    {
        $this->failQueries('count(*)');
        Schema::shouldReceive('hasTable')->with('users')->andReturn(false);

        $this->assertFalse(Setting::setupCompleted());
    }

    public function test_setup_state_is_unknown_when_the_database_is_unreachable()
    {
        User::factory()->superuser()->create();
        $this->failQueries();

        $this->expectException(SetupStateUnknown::class);

        Setting::setupCompleted();
    }

    public function test_setup_state_is_unknown_when_a_query_fails_but_the_tables_exist()
    {
        // The count failed (connection lost), the next query reached the database again.
        User::factory()->superuser()->create();
        $this->failQueries('count(*)');

        $this->expectException(SetupStateUnknown::class);

        Setting::setupCompleted();
    }

    public function test_every_route_fails_closed_while_the_database_is_unreachable()
    {
        User::factory()->superuser()->create(['username' => 'opadmin']);
        $this->failQueries();

        $this->get('/login')->assertStatus(503);
        $this->get(route('setup'))->assertStatus(503);
        $this->get(route('setup.user'))->assertStatus(503);
        $this->post(route('setup.user.save'), $this->firstAdminPayload())->assertStatus(503);
        $this->post(route('setup.migrate'))->assertStatus(503);

        $this->failQueries(null);
        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'setup-attacker']);
        $this->assertDatabaseCount('users', 1);
    }

    public function test_first_admin_is_refused_when_a_user_exists_even_if_the_setup_check_let_the_request_in()
    {
        // The race this guards against: the setup check failed while the database was
        // restarting, and the database is back by the time the controller runs.
        User::factory()->superuser()->create(['username' => 'opadmin']);
        $settingsBefore = Setting::count();

        $this->withoutMiddleware(CheckForSetup::class)
            ->post(route('setup.user.save'), $this->firstAdminPayload())
            ->assertRedirect(config('app.url'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'setup-attacker']);
        $this->assertDatabaseCount('users', 1);
        $this->assertEquals($settingsBefore, Setting::count());
    }

    public function test_first_admin_is_refused_when_only_a_deleted_user_exists()
    {
        User::factory()->superuser()->deleted()->create(['username' => 'opadmin']);

        $this->withoutMiddleware(CheckForSetup::class)
            ->post(route('setup.user.save'), $this->firstAdminPayload())
            ->assertRedirect(config('app.url'));

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['username' => 'setup-attacker']);
    }

    public function test_first_admin_is_still_created_on_a_fresh_install()
    {
        $this->assertDatabaseEmpty('users');

        $this->post(route('setup.user.save'), $this->firstAdminPayload())
            ->assertRedirectToRoute('setup.done');

        $this->assertAuthenticated();
        $this->assertDatabaseHas('users', ['username' => 'setup-attacker']);
        $this->assertTrue(Setting::setupCompleted());
    }
}
