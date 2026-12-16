<?php

namespace Tests\Feature\Manufacturers;

use App\Models\Company;
use App\Models\Manufacturer;
use App\Models\User;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-v6xm-784v-76gg.
 *
 * `POST /manufacturers/seed` previously authorized only
 * `manufacturers.view`. Under FMCS the seeder's superuser lookup
 * ran through CompanyableScope, so a non-superuser outside the
 * acting user's companies was invisible and the fallback branch
 * created a new activated superuser with the factory default
 * password. The fix (a) gates the route and the view on
 * superuser, (b) strips the tenant scope on the seeder's superuser
 * lookup, and (c) fails closed instead of minting a known-password
 * admin when no superuser exists.
 */
class ManufacturerSeedAuthorizationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The populate action walks Storage::disk('public') to copy
        // the manufacturer logos into public/uploads/manufacturers.
        // Fake the disk so successful-path tests do not touch the
        // real local uploads directory (including the tracked
        // .gitignore in that folder).
        Storage::fake('public');
    }

    public function test_read_only_tenant_member_cannot_trigger_seed(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA] = Company::factory()->count(2)->create();

        $readonly = $companyA->users()->save(User::factory()->make([
            'permissions' => json_encode(['manufacturers.view' => '1']),
        ]));

        $response = $this->actingAs($readonly)
            ->post(route('manufacturers.seed'));

        $response->assertForbidden();
        $this->assertSame(0, Manufacturer::withTrashed()->count(), 'Seed route must not run for a non-superuser.');
        $this->assertDatabaseMissing('users', ['username' => 'admin']);
    }

    public function test_read_only_tenant_member_does_not_see_seed_form(): void
    {
        // The pre-fix index view rendered the seed button to any
        // viewer when the manufacturers table was empty, which is
        // how a non-malicious read-only user could click it by
        // accident. Gate it on superuser in the template too.
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA] = Company::factory()->count(2)->create();

        $readonly = $companyA->users()->save(User::factory()->make([
            'permissions' => json_encode(['manufacturers.view' => '1']),
        ]));

        $response = $this->actingAs($readonly)
            ->get(route('manufacturers.index'))
            ->assertOk();

        $response->assertDontSee(route('manufacturers.seed'), false);
    }

    public function test_superuser_can_trigger_seed_and_no_new_admin_is_created(): void
    {
        // Positive counter-case for both the route authz and the
        // fail-closed seeder. The seeder should use the acting
        // superuser's id for created_by rather than minting a new
        // admin, so no `admin` user shows up after the run.
        $superuser = User::factory()->superuser()->create(['username' => 'rootadmin']);

        $this->actingAs($superuser)
            ->post(route('manufacturers.seed'))
            ->assertRedirect(route('manufacturers.index'));

        $this->assertGreaterThan(0, Manufacturer::withTrashed()->count());
        $this->assertDatabaseMissing('users', ['username' => 'admin']);
    }

    public function test_populate_uses_acting_user_id_regardless_of_other_superusers(): void
    {
        // The web populate path bypasses any superuser lookup
        // entirely by passing auth()->id() directly to the Action.
        // Pin that behavior: the acting superuser's id ends up on
        // every seeded manufacturer's created_by column, so even
        // under strict FMCS where a different superuser exists
        // outside the acting user's companies, there is no fallback
        // "mint an admin" branch to trip.
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        User::factory()->superuser()->create(['username' => 'rootadmin']);

        [$companyA] = Company::factory()->count(1)->create();
        $actingSuperuser = $companyA->users()->save(User::factory()->superuser()->make([
            'username' => 'company.a.super',
        ]));

        $this->actingAs($actingSuperuser)
            ->post(route('manufacturers.seed'))
            ->assertRedirect(route('manufacturers.index'));

        $this->assertGreaterThan(0, Manufacturer::count());
        $this->assertDatabaseHas('manufacturers', ['created_by' => $actingSuperuser->id]);
        $this->assertDatabaseMissing('users', ['username' => 'admin']);
    }
}
