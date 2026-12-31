<?php

namespace Tests\Feature\SyncAdapters;

use App\Casts\SnipeCrypt;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\Models\User;
use App\SyncAdapters\HostInventoryRecord;
use App\SyncAdapters\SyncAdapter;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-vhcx-rxcf-578x. Sync adapters that
 * resolve a vendor-reported user identity bypass the FMCS checkout
 * gate and can assign a company-A asset to a company-B user,
 * stranding the asset outside its owning tenant and copying the
 * company-B user's location onto it.
 *
 * Fix guards `applyUserAssignment` with `$asset->canCheckoutTo($user)`
 * so cross-company matches are refused with a warning log.
 */
class UserAssignmentFmcsScopeTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->rtd()->create();
    }

    public function test_cross_company_match_is_refused_under_fmcs(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        // Seed an existing Company A asset the sync will update.
        $asset = Asset::factory()->for($companyA)->create([
            'serial' => 'STRANDED-ASSET-1',
        ]);

        // userB belongs only to Company B but shares the email the
        // vendor sync will report.
        $userB = $companyB->users()->save(User::factory()->make([
            'email' => 'shared@example.test',
        ]));

        $fleet = $this->configuredFleet($companyA->id);
        SyncAdapterConfig::put($fleet->id, 'user_match_strategy', 'email');

        SyncAdapter::syncFromRecord(new HostInventoryRecord(
            sourceKey: 'fleet',
            sourceId: 'stranded-1',
            hostname: 'company-a-host',
            hardwareSerial: 'STRANDED-ASSET-1',
            hardwareModel: 'MacBook Pro',
            assignedUserEmail: 'shared@example.test',
        ));

        $asset->refresh();

        $this->assertSame(
            $companyA->id,
            (int) $asset->company_id,
            'Asset must remain in its owning company.',
        );
        $this->assertNull(
            $asset->assigned_to,
            'Cross-company user match must not strand the asset. The sync should refuse the assignment, not silently reassign.',
        );
    }

    public function test_same_company_match_still_assigns(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();
        $userA = $companyA->users()->save(User::factory()->make([
            'email' => 'alice@example.test',
        ]));

        $fleet = $this->configuredFleet($companyA->id);
        SyncAdapterConfig::put($fleet->id, 'user_match_strategy', 'email');

        SyncAdapter::syncFromRecord(new HostInventoryRecord(
            sourceKey: 'fleet',
            sourceId: 'same-company-1',
            hostname: 'alice-laptop',
            hardwareSerial: 'SAME-CO-SERIAL',
            hardwareModel: 'MacBook Pro',
            assignedUserEmail: 'alice@example.test',
        ));

        $asset = Asset::where('serial', 'SAME-CO-SERIAL')->firstOrFail();

        $this->assertSame($userA->id, (int) $asset->assigned_to, 'Same-company user match must still assign.');
    }

    private function configuredFleet(int $companyId): SyncAdapterInstance
    {
        $instance = SyncAdapterInstance::where('slug', 'fleet')->firstOrFail();
        $instance->company_id = $companyId;
        $instance->save();
        SyncAdapterConfig::put($instance->id, 'url', 'https://example.com/fleet');
        SyncAdapterConfig::put($instance->id, 'token', SnipeCrypt::encrypt('fake-token'));

        return $instance->fresh();
    }
}
