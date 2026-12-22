<?php

namespace Tests\Feature\Api;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\User;
use Tests\TestCase;

class RestorePolicyLockoutTest extends TestCase
{
    public function test_non_admin_with_delete_assets_permission_can_restore_deleted_asset(): void
    {
        $asset = Asset::factory()->create();
        $asset->delete();

        $actor = User::factory()->deleteAssets()->create();

        $this->actingAsForApi($actor)
            ->postJson(route('api.assets.restore', ['asset_id' => $asset->id]))
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertNotSoftDeleted($asset);
    }

    public function test_non_admin_with_delete_assets_permission_cannot_restore_other_company_asset_under_fmcs(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $assetInB = Asset::factory()->for($companyB)->create();
        $assetInB->delete();

        $actorInA = User::factory()->forCompany($companyA)->deleteAssets()->create();

        $this->actingAsForApi($actorInA)
            ->postJson(route('api.assets.restore', ['asset_id' => $assetInB->id]))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertSoftDeleted($assetInB);
    }

    public function test_non_admin_with_delete_accessories_permission_can_restore_and_bulk_restore(): void
    {
        $single = Accessory::factory()->create();
        $single->delete();

        $bulk = Accessory::factory()->create();
        $bulk->delete();

        $actor = User::factory()->deleteAccessories()->create();

        $this->actingAsForApi($actor)
            ->postJson(route('api.accessories.restore', ['id' => $single->id]))
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertNotSoftDeleted($single);

        $this->actingAsForApi($actor)
            ->postJson(route('api.accessories.bulkrestore'), ['ids' => [$bulk->id]])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.restored', 1);

        $this->assertNotSoftDeleted($bulk);
    }

    public function test_user_without_delete_accessories_permission_cannot_restore_deleted_accessory(): void
    {
        $accessory = Accessory::factory()->create();
        $accessory->delete();

        $this->actingAsForApi(User::factory()->create())
            ->postJson(route('api.accessories.restore', ['id' => $accessory->id]))
            ->assertForbidden();

        $this->assertSoftDeleted($accessory);
    }

    public function test_non_admin_with_delete_components_permission_can_restore_and_bulk_restore(): void
    {
        $single = Component::factory()->create();
        $single->delete();

        $bulk = Component::factory()->create();
        $bulk->delete();

        $actor = User::factory()->deleteComponents()->create();

        $this->actingAsForApi($actor)
            ->postJson(route('api.components.restore', ['id' => $single->id]))
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertNotSoftDeleted($single);

        $this->actingAsForApi($actor)
            ->postJson(route('api.components.bulkrestore'), ['ids' => [$bulk->id]])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.restored', 1);

        $this->assertNotSoftDeleted($bulk);
    }

    public function test_non_admin_with_delete_consumables_permission_can_restore_and_bulk_restore(): void
    {
        $single = Consumable::factory()->create();
        $single->delete();

        $bulk = Consumable::factory()->create();
        $bulk->delete();

        $actor = User::factory()->deleteConsumables()->create();

        $this->actingAsForApi($actor)
            ->postJson(route('api.consumables.restore', ['id' => $single->id]))
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertNotSoftDeleted($single);

        $this->actingAsForApi($actor)
            ->postJson(route('api.consumables.bulkrestore'), ['ids' => [$bulk->id]])
            ->assertOk()
            ->assertStatusMessageIs('success')
            ->assertJsonPath('payload.restored', 1);

        $this->assertNotSoftDeleted($bulk);
    }
}
