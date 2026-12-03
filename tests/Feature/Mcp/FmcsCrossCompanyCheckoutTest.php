<?php

namespace Tests\Feature\Mcp;

use App\Exceptions\CheckoutNotAllowed;
use App\Mcp\Tools\CheckoutAccessoryTool;
use App\Mcp\Tools\CheckoutAssetTool;
use App\Mcp\Tools\CheckoutComponentTool;
use App\Mcp\Tools\CheckoutConsumableTool;
use App\Mcp\Tools\CheckoutLicenseTool;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use App\Services\AssetCheckoutService;
use Laravel\Mcp\Request;
use Tests\TestCase;

/**
 * FMCS cross-company checkout coverage for the five MCP checkout tools
 * and the shared AssetCheckoutService. Every tool mirrors the REST
 * path's canCheckoutTo($target) gate. The service enforces the same
 * check as defense-in-depth so a future caller that skips the tool
 * still cannot land a cross-tenant assignment.
 */
class FmcsCrossCompanyCheckoutTest extends TestCase
{
    private Company $companyA;

    private Company $companyB;

    private User $actor;

    protected function setUp(): void
    {
        parent::setUp();

        [$this->companyA, $this->companyB] = Company::factory()->count(2)->create();

        // Actor belongs to both companies and holds every write perm
        // the five tools require. Target users below belong to
        // company B only, so each checkout crosses a boundary the
        // actor cannot bridge under FMCS.
        $this->actor = User::factory()
            ->checkoutAssets()
            ->checkoutAccessories()
            ->checkoutLicenses()
            ->create();
        $this->companyA->users()->attach($this->actor);
        $this->companyB->users()->attach($this->actor);

        $this->settings->enableMultipleFullCompanySupport();
        $this->actingAs($this->actor);
    }

    public function test_checkout_asset_tool_rejects_cross_company_user_target()
    {
        $asset = Asset::factory()->create(['company_id' => $this->companyA->id]);
        $target = $this->userInCompany($this->companyB);

        $response = resolve(CheckoutAssetTool::class)->handle(new Request([
            'id' => $asset->id,
            'checkout_to_type' => 'user',
            'assigned_user' => $target->id,
        ]));

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'assigned_to' => null,
            'assigned_type' => null,
        ]);
    }

    public function test_checkout_accessory_tool_rejects_cross_company_user_target()
    {
        $accessory = Accessory::factory()->create(['company_id' => $this->companyA->id]);
        $target = $this->userInCompany($this->companyB);

        $response = resolve(CheckoutAccessoryTool::class)->handle(new Request([
            'id' => $accessory->id,
            'checkout_to_type' => 'user',
            'assigned_user' => $target->id,
        ]));

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('accessories_checkout', [
            'accessory_id' => $accessory->id,
            'assigned_to' => $target->id,
            'assigned_type' => User::class,
        ]);
    }

    public function test_checkout_consumable_tool_rejects_cross_company_user_target()
    {
        $consumable = Consumable::factory()
            ->create(['company_id' => $this->companyA->id, 'qty' => 5]);
        $target = $this->userInCompany($this->companyB);

        $response = resolve(CheckoutConsumableTool::class)->handle(new Request([
            'id' => $consumable->id,
            'assigned_to' => $target->id,
        ]));

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('consumables_users', [
            'consumable_id' => $consumable->id,
            'assigned_to' => $target->id,
        ]);
    }

    public function test_checkout_component_tool_rejects_cross_company_asset_target()
    {
        $component = Component::factory()
            ->create(['company_id' => $this->companyA->id, 'qty' => 5]);
        $targetAsset = Asset::factory()->create(['company_id' => $this->companyB->id]);

        $response = resolve(CheckoutComponentTool::class)->handle(new Request([
            'id' => $component->id,
            'asset_id' => $targetAsset->id,
            'assigned_qty' => 1,
        ]));

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('components_assets', [
            'component_id' => $component->id,
            'asset_id' => $targetAsset->id,
        ]);
    }

    public function test_checkout_license_tool_rejects_cross_company_user_target()
    {
        $license = License::factory()->create(['company_id' => $this->companyA->id, 'seats' => 2]);
        $target = $this->userInCompany($this->companyB);

        $response = resolve(CheckoutLicenseTool::class)->handle(new Request([
            'id' => $license->id,
            'assigned_to' => $target->id,
        ]));

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('license_seats', [
            'license_id' => $license->id,
            'assigned_to' => $target->id,
        ]);
    }

    public function test_checkout_license_tool_rejects_cross_company_asset_target()
    {
        $license = License::factory()->create(['company_id' => $this->companyA->id, 'seats' => 2]);
        $targetAsset = Asset::factory()->create(['company_id' => $this->companyB->id]);

        $response = resolve(CheckoutLicenseTool::class)->handle(new Request([
            'id' => $license->id,
            'asset_id' => $targetAsset->id,
        ]));

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('license_seats', [
            'license_id' => $license->id,
            'asset_id' => $targetAsset->id,
        ]);
    }

    public function test_asset_checkout_service_rejects_cross_company_target_even_if_caller_skips_the_gate()
    {
        $asset = Asset::factory()->create(['company_id' => $this->companyA->id]);
        $target = $this->userInCompany($this->companyB);

        $this->expectException(CheckoutNotAllowed::class);
        try {
            resolve(AssetCheckoutService::class)->checkout($asset, $target, $this->actor);
        } finally {
            $this->assertDatabaseHas('assets', [
                'id' => $asset->id,
                'assigned_to' => null,
                'assigned_type' => null,
            ]);
        }
    }

    public function test_asset_checkout_service_rejects_license_seat_propagation_across_companies()
    {
        // The asset is in company A, carries a seat on a license
        // also in A, and is being checked out to a user in only B.
        // Without the seat-side guard the seat would silently
        // migrate to the cross-company user while the top-level
        // asset check passed.
        $asset = $this->companyA->assets()->save(Asset::factory()->make());
        $license = License::factory()->create(['company_id' => $this->companyA->id, 'seats' => 1]);
        LicenseSeat::where('license_id', $license->id)->first()->update(['asset_id' => $asset->id]);
        $target = $this->userInCompany($this->companyA);
        $target->companies()->attach($this->companyB);

        // Top-level gate passes (asset in A, target reachable in A),
        // but the propagation path must still reject when the
        // underlying seat's license cannot reach the target. Lift
        // the license out of company A so the seat path trips while
        // the asset path still passes.
        $license->company_id = $this->companyB->id;
        $license->save();
        $targetAOnly = $this->userInCompany($this->companyA);

        $this->expectException(CheckoutNotAllowed::class);
        try {
            resolve(AssetCheckoutService::class)->checkout($asset->fresh(), $targetAOnly, $this->actor);
        } finally {
            $this->assertDatabaseHas('license_seats', [
                'license_id' => $license->id,
                'assigned_to' => null,
            ]);
        }
    }

    public function test_same_company_checkout_still_succeeds_via_asset_tool()
    {
        // Regression guard: the new gate must not block in-tenant
        // checkouts. Without this, every green-path checkout test
        // in the project would still pass while customers lose the
        // normal flow.
        $asset = Asset::factory()->create(['company_id' => $this->companyA->id]);
        $target = $this->userInCompany($this->companyA);

        $content = resolve(CheckoutAssetTool::class)->handle(new Request([
            'id' => $asset->id,
            'checkout_to_type' => 'user',
            'assigned_user' => $target->id,
        ]))->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'assigned_to' => $target->id,
            'assigned_type' => User::class,
        ]);
    }

    private function userInCompany(Company $company): User
    {
        $user = User::factory()->create();
        $company->users()->attach($user);

        return $user;
    }
}
