<?php

/**
 * A database that is restarting must not look like a fresh install: the setup
 * wizard would then create a superuser for anyone who asks.
 */

namespace Tests\Feature\Setup;

use App\Exceptions\SetupStateUnknown;
use App\Http\Middleware\CheckForSetup;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PDOException;

function firstAdminPayload(): array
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

/**
 * Make queries fail the way a stopped or restarting MySQL/MariaDB server does.
 * Only queries containing $containing fail ('' = every query, null = none).
 */
function failQueries(?string $containing = ''): void
{
    if (! test()->outageHookRegistered) {
        DB::connection()->beforeExecuting(function (string $query) {
            if (test()->failingQueries !== null && str_contains($query, test()->failingQueries)) {
                throw new PDOException('SQLSTATE[HY000] [2002] Connection refused');
            }
        });
        test()->outageHookRegistered = true;
    }

    test()->failingQueries = $containing;
}

beforeEach(function () {
    $this->outageHookRegistered = false;
    $this->failingQueries = null;
});

afterEach(function () {
    $this->failingQueries = null;
});

test('setup is not complete without users', function () {
    $this->assertDatabaseEmpty('users');

    expect(Setting::setupCompleted())->toBeFalse();
});

test('setup is complete with a user and settings', function () {
    User::factory()->superuser()->create();

    expect(Setting::setupCompleted())->toBeTrue();
});

test('setup is not complete when the tables do not exist', function () {
    failQueries('count(*)');
    Schema::shouldReceive('hasTable')->with('users')->andReturn(false);

    expect(Setting::setupCompleted())->toBeFalse();
});

test('setup state is unknown when the database is unreachable', function () {
    User::factory()->superuser()->create();
    failQueries();

    test()->expectException(SetupStateUnknown::class);

    Setting::setupCompleted();
});

test('setup state is unknown when a query fails but the tables exist', function () {
    // The count failed (connection lost), the next query reached the database again.
    User::factory()->superuser()->create();
    failQueries('count(*)');

    test()->expectException(SetupStateUnknown::class);

    Setting::setupCompleted();
});

test('every route fails closed while the database is unreachable', function () {
    User::factory()->superuser()->create(['username' => 'opadmin']);
    failQueries();

    $this->get('/login')->assertStatus(503);
    $this->get(route('setup'))->assertStatus(503);
    $this->get(route('setup.user'))->assertStatus(503);
    $this->post(route('setup.user.save'), firstAdminPayload())->assertStatus(503);
    $this->post(route('setup.migrate'))->assertStatus(503);

    failQueries(null);
    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['username' => 'setup-attacker']);
    $this->assertDatabaseCount('users', 1);
});

test('first admin is refused when a user exists even if the setup check let the request in', function () {
    // The race this guards against: the setup check failed while the database was
    // restarting, and the database is back by the time the controller runs.
    User::factory()->superuser()->create(['username' => 'opadmin']);
    $settingsBefore = Setting::count();

    $this->withoutMiddleware(CheckForSetup::class)
        ->post(route('setup.user.save'), firstAdminPayload())
        ->assertRedirect(config('app.url'));

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['username' => 'setup-attacker']);
    $this->assertDatabaseCount('users', 1);
    expect(Setting::count())->toEqual($settingsBefore);
});

test('first admin is refused when only a deleted user exists', function () {
    User::factory()->superuser()->deleted()->create(['username' => 'opadmin']);

    $this->withoutMiddleware(CheckForSetup::class)
        ->post(route('setup.user.save'), firstAdminPayload())
        ->assertRedirect(config('app.url'));

    $this->assertGuest();
    $this->assertDatabaseMissing('users', ['username' => 'setup-attacker']);
});

test('first admin is still created on a fresh install', function () {
    $this->assertDatabaseEmpty('users');

    $this->post(route('setup.user.save'), firstAdminPayload())
        ->assertRedirectToRoute('setup.done');

    $this->assertAuthenticated();
    $this->assertDatabaseHas('users', ['username' => 'setup-attacker']);
    expect(Setting::setupCompleted())->toBeTrue();
});
