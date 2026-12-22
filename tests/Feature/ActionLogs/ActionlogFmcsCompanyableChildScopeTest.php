<?php

namespace Tests\Feature\ActionLogs;

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-q97p-vcgp-rpf5 / GHSA-7v4x-p6xm-7w8x.
 *
 * Covers the CompanyableChild + Company half of action_logs tenant
 * scoping. Maintenance and LicenseSeat are tenant data but belong to a
 * parent asset / license rather than carrying their own company_id
 * column. Company IS the tenant but its table has no self-referential
 * company_id. All three classes previously fell into the "safe global
 * config" branch of applyCrossCompanyScope, so NULL-company action_logs
 * rows for these item_types were visible to every tenant through the
 * Activity Report and Recent Activity dashboard widget.
 *
 * Fix:
 *  - Write side: Actionlog::resolveCompanyIdFromModelClass now resolves
 *    Company (self) so new Company rows stamp a company_id instead of
 *    writing NULL. CompanyableChild types intentionally keep writing
 *    NULL so inheritance from the parent stays dynamic (asset transfer
 *    carries its action_log history).
 *  - Read side: applyCrossCompanyScope treats Company + every
 *    CompanyableChild model as tenant-scoped. NULL-company rows are
 *    only visible when the item is visible through its own scope, which
 *    for CompanyableChild walks the parent dynamically.
 *
 * FMCS has three modes: strict (null_company_is_floater=0), floater
 * (null_company_is_floater=1), and location-scoped (scope_locations_fmcs=1).
 * Every assertion runs under each so a future scope change that only
 * holds in one mode fails here loudly.
 */
class ActionlogFmcsCompanyableChildScopeTest extends TestCase
{
    private function makeViewerInCompany(Company $company, array $permissionKeys = ['reports.view']): User
    {
        $permissions = [];
        foreach ($permissionKeys as $key) {
            $permissions[$key] = '1';
        }

        return $company->users()->save(
            User::factory()->make(['permissions' => json_encode($permissions)])
        );
    }

    /**
     * @return array<string, array{callable}>
     */
    public static function fmcsModes(): array
    {
        return [
            'strict' => [
                fn (TestCase $t) => $t->settings->enableMultipleFullCompanySupport()->disableFloaterMode(),
            ],
            'floater' => [
                fn (TestCase $t) => $t->settings->enableFloaterMode(),
            ],
            'location_scoped' => [
                fn (TestCase $t) => $t->settings
                    ->enableScopedLocationsWithFullMultipleCompanySupport()
                    ->disableFloaterMode(),
            ],
        ];
    }

    /**
     * @dataProvider fmcsModes
     */
    public function test_null_company_maintenance_log_is_hidden_from_other_tenant(callable $mode): void
    {
        $mode($this);
        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $viewer = $this->makeViewerInCompany($companyB);

        $asset = Asset::factory()->create(['company_id' => $companyA->id]);
        $maintenance = Maintenance::factory()->create(['asset_id' => $asset->id]);

        $leakedNote = Actionlog::factory()->create([
            'item_type' => Maintenance::class,
            'item_id' => $maintenance->id,
            'company_id' => null,
            'note' => 'secret company-A maintenance note',
        ]);

        $this->actingAs($viewer);

        $this->assertNotContains(
            $leakedNote->id,
            Actionlog::query()->pluck('id')->all(),
            'CompanyableChild (Maintenance) NULL-company row must not be visible to a reporter in a different company.'
        );
    }

    /**
     * @dataProvider fmcsModes
     */
    public function test_maintenance_log_visible_to_owning_tenant(callable $mode): void
    {
        $mode($this);
        [$companyA] = Company::factory()->count(2)->create();

        $viewer = $this->makeViewerInCompany($companyA);

        $asset = Asset::factory()->create(['company_id' => $companyA->id]);
        $maintenance = Maintenance::factory()->create(['asset_id' => $asset->id]);

        $log = Actionlog::factory()->create([
            'item_type' => Maintenance::class,
            'item_id' => $maintenance->id,
            'company_id' => null,
        ]);

        // The CompanyableChildScope on Maintenance filters by location
        // when scope_locations_fmcs is on. Give the viewer a location
        // tied to Company A so the parent Asset is visible to them.
        $location = Location::factory()->create([
            'company_id' => $companyA->id,
            'manager_id' => $viewer->id,
        ]);
        $asset->location_id = $location->id;
        $asset->rtd_location_id = $location->id;
        $asset->save();
        $viewer->location_id = $location->id;
        $viewer->save();

        $this->actingAs($viewer);

        $this->assertContains(
            $log->id,
            Actionlog::query()->pluck('id')->all(),
            'Owner-tenant reporter must still see legacy NULL-company Maintenance log rows for assets they own.'
        );
    }

    /**
     * @dataProvider fmcsModes
     */
    public function test_null_company_license_seat_log_is_hidden_from_other_tenant(callable $mode): void
    {
        $mode($this);
        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $viewer = $this->makeViewerInCompany($companyB);

        $license = License::factory()->create(['company_id' => $companyA->id]);
        $seat = LicenseSeat::factory()->create(['license_id' => $license->id]);

        $leaked = Actionlog::factory()->create([
            'item_type' => LicenseSeat::class,
            'item_id' => $seat->id,
            'company_id' => null,
            'log_meta' => json_encode([
                'notes' => ['old' => '', 'new' => 'secret company-A seat note'],
            ]),
        ]);

        $this->actingAs($viewer);

        $this->assertNotContains(
            $leaked->id,
            Actionlog::query()->pluck('id')->all(),
            'LicenseSeat NULL-company row must not be visible to a reporter in a different company.'
        );
    }

    /**
     * @dataProvider fmcsModes
     */
    public function test_null_company_company_log_is_hidden_from_other_tenant(callable $mode): void
    {
        $mode($this);
        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $viewer = $this->makeViewerInCompany($companyB);

        $leaked = Actionlog::factory()->create([
            'item_type' => Company::class,
            'item_id' => $companyA->id,
            'company_id' => null,
            'note' => 'secret company-A diff',
        ]);

        $this->actingAs($viewer);

        $this->assertNotContains(
            $leaked->id,
            Actionlog::query()->pluck('id')->all(),
            'Company item-type NULL-company row must not be visible to a reporter in a different company.'
        );
    }

    /**
     * @dataProvider fmcsModes
     */
    public function test_company_log_visible_to_members_of_that_company(callable $mode): void
    {
        $mode($this);
        [$companyA] = Company::factory()->count(2)->create();

        $viewer = $this->makeViewerInCompany($companyA);

        $log = Actionlog::factory()->create([
            'item_type' => Company::class,
            'item_id' => $companyA->id,
            'company_id' => null,
        ]);

        $this->actingAs($viewer);

        $this->assertContains(
            $log->id,
            Actionlog::query()->pluck('id')->all(),
            'A member of the subject company must still see NULL-company log rows for their own company.'
        );
    }

    public function test_write_side_keeps_null_on_new_maintenance_log(): void
    {
        // CompanyableChild intentionally does not stamp company_id at
        // write time. Visibility is resolved dynamically through
        // CompanyableChildScope on the parent, so a legacy row keeps
        // following the asset on transfer instead of being frozen to
        // today's owner. See applyCrossCompanyScope's NULL-company path.
        $this->settings->enableMultipleFullCompanySupport();
        [$companyA] = Company::factory()->count(1)->create();

        $asset = Asset::factory()->create(['company_id' => $companyA->id]);
        $maintenance = Maintenance::factory()->create(['asset_id' => $asset->id]);

        $log = Actionlog::factory()->create([
            'item_type' => Maintenance::class,
            'item_id' => $maintenance->id,
        ]);

        $this->assertNull(
            $log->fresh()->company_id,
            'CompanyableChild (Maintenance) action_log rows must not freeze a parent company_id at write time.'
        );
    }

    public function test_write_side_keeps_null_on_new_license_seat_log(): void
    {
        // Same inheritance rationale as Maintenance above.
        $this->settings->enableMultipleFullCompanySupport();
        [$companyA] = Company::factory()->count(1)->create();

        $license = License::factory()->create(['company_id' => $companyA->id]);
        $seat = LicenseSeat::factory()->create(['license_id' => $license->id]);

        $log = Actionlog::factory()->create([
            'item_type' => LicenseSeat::class,
            'item_id' => $seat->id,
        ]);

        $this->assertNull(
            $log->fresh()->company_id,
            'CompanyableChild (LicenseSeat) action_log rows must not freeze a parent company_id at write time.'
        );
    }

    public function test_maintenance_log_follows_asset_on_company_transfer(): void
    {
        // Dynamic inheritance: after an asset moves from Company A to
        // Company B, the NULL-company Maintenance log rows attached to
        // the asset's maintenance become visible to B (the new owner)
        // and stop being visible to A. applyCrossCompanyScope delegates
        // to Maintenance::query() which walks the current parent.
        $this->settings->enableMultipleFullCompanySupport();
        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $asset = Asset::factory()->create(['company_id' => $companyA->id]);
        $maintenance = Maintenance::factory()->create(['asset_id' => $asset->id]);

        $log = Actionlog::factory()->create([
            'item_type' => Maintenance::class,
            'item_id' => $maintenance->id,
            'company_id' => null,
        ]);

        $asset->company_id = $companyB->id;
        $asset->save();

        $viewerB = $this->makeViewerInCompany($companyB);
        $this->actingAs($viewerB);
        $this->assertContains(
            $log->id,
            Actionlog::query()->pluck('id')->all(),
            'After transfer to Company B, NULL-company Maintenance log must follow the asset and be visible to B.'
        );

        $viewerA = $this->makeViewerInCompany($companyA);
        $this->actingAs($viewerA);
        $this->assertNotContains(
            $log->id,
            Actionlog::query()->pluck('id')->all(),
            'After transfer away from Company A, the Maintenance log must stop being visible to A.'
        );
    }

    public function test_write_side_stamps_company_on_new_company_log(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        [$companyA] = Company::factory()->count(1)->create();

        $log = Actionlog::factory()->create([
            'item_type' => Company::class,
            'item_id' => $companyA->id,
        ]);

        $this->assertSame(
            $companyA->id,
            (int) $log->fresh()->company_id,
            'resolveCompanyIdFromModelClass must map Company::class to the row id itself.'
        );
    }

    public function test_registry_includes_every_companyable_child_model(): void
    {
        $registry = Actionlog::companyableChildItemTables();

        foreach (glob(app_path('Models/*.php')) as $file) {
            $class = 'App\\Models\\'.basename($file, '.php');
            if ($class === Actionlog::class) {
                continue;
            }
            if (! class_exists($class) || ! is_subclass_of($class, \Illuminate\Database\Eloquent\Model::class)) {
                continue;
            }
            if ((new \ReflectionClass($class))->isAbstract()) {
                continue;
            }
            if (! is_subclass_of($class, \App\Models\Contracts\CompanyableChild::class)) {
                continue;
            }

            $this->assertArrayHasKey(
                $class,
                $registry,
                "{$class} implements CompanyableChild but is missing from Actionlog::companyableChildItemTables(). Legacy NULL-company action_logs rows for this item_type will leak cross-tenant."
            );
        }
    }
}
