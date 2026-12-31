<?php

namespace Tests\Feature\Checkouts\Ui;

use App\Models\Asset;
use App\Models\Company;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-wqgw-j27r-9mq7. The FMCS gate on
 * `BulkAssetsController::storeCheckout` plucked company_ids with
 * `->filter()->unique()`, which stripped null-company entries before
 * counting and then only validated `canCheckoutTo` on the first-pk
 * row. Two bypass shapes:
 *
 *   1. Mixed selection [null-asset, cross-company-asset]: the null
 *      entry ordered first by primary key passed canCheckoutTo under
 *      floater mode, so the FMCS gate said "ok" and the cross-
 *      company asset got checked out anyway.
 *   2. All-null selection under strict mode: `$company_ids` was
 *      empty, so `isNotEmpty()` was false and the whole FMCS block
 *      was skipped even though canCheckoutTo would refuse under
 *      strict mode.
 *
 * Fix runs canCheckoutTo on every selected asset and rejects the
 * whole bulk if any asset fails the gate.
 */
class BulkAssetCheckoutFmcsScopeTest extends TestCase
{
    public function test_mixed_null_plus_cross_company_selection_is_rejected_under_floater_mode(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        // Asset with lower pk is null-company (floater-reachable).
        // Asset with higher pk is companyB-only.
        $nullAsset = Asset::factory()->create(['company_id' => null]);
        $companyBAsset = Asset::factory()->for($companyB)->create();

        $targetUserInA = $companyA->users()->save(User::factory()->make());

        $actor = User::factory()->checkoutAssets()->create();

        $this->actingAs($actor)
            ->post(route('hardware.bulkcheckout.store'), [
                'selected_assets' => [$nullAsset->id, $companyBAsset->id],
                'checkout_to_type' => 'user',
                'assigned_user' => $targetUserInA->id,
                'assigned_asset' => null,
                'checkout_at' => null,
                'expected_checkin' => null,
                'note' => null,
            ])
            ->assertSessionHas('error');

        $this->assertNull(
            $companyBAsset->fresh()->assigned_to,
            'Mixed null + cross-company selection must not slip the cross-company asset through.',
        );
    }

    public function test_all_null_selection_is_rejected_under_strict_fmcs(): void
    {
        // Strict mode: a null-company asset should NOT be checkoutable
        // to a company-scoped target.
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();

        $nullAsset = Asset::factory()->create(['company_id' => null]);
        $targetUserInA = $companyA->users()->save(User::factory()->make());

        $actor = User::factory()->checkoutAssets()->superuser()->create();

        $this->actingAs($actor)
            ->post(route('hardware.bulkcheckout.store'), [
                'selected_assets' => [$nullAsset->id],
                'checkout_to_type' => 'user',
                'assigned_user' => $targetUserInA->id,
                'assigned_asset' => null,
                'checkout_at' => null,
                'expected_checkin' => null,
                'note' => null,
            ])
            ->assertSessionHas('error');

        $this->assertNull(
            $nullAsset->fresh()->assigned_to,
            'All-null selection must still go through canCheckoutTo under strict FMCS.',
        );
    }

    public function test_same_company_bulk_still_proceeds(): void
    {
        // Positive-control regression: same-company bulk must still
        // complete the checkout after the fix.
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();

        $assetOne = Asset::factory()->for($companyA)->create();
        $assetTwo = Asset::factory()->for($companyA)->create();
        $targetUserInA = $companyA->users()->save(User::factory()->make());

        $actor = User::factory()->checkoutAssets()->superuser()->create();

        $this->actingAs($actor)
            ->post(route('hardware.bulkcheckout.store'), [
                'selected_assets' => [$assetOne->id, $assetTwo->id],
                'checkout_to_type' => 'user',
                'assigned_user' => $targetUserInA->id,
                'assigned_asset' => null,
                'checkout_at' => null,
                'expected_checkin' => null,
                'note' => null,
            ])
            ->assertSessionMissing('error');

        $this->assertSame($targetUserInA->id, (int) $assetOne->fresh()->assigned_to);
        $this->assertSame($targetUserInA->id, (int) $assetTwo->fresh()->assigned_to);
    }
}
