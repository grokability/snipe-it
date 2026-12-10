<?php

namespace Tests\Feature\OrderItems\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\User;
use Tests\TestCase;

class GetOrderItemsAuthorizationTest extends TestCase
{
    public function test_user_without_assets_view_cannot_list_order_items_for_a_model(): void
    {
        $model = AssetModel::factory()->create();
        Asset::factory()->count(2)->create(['model_id' => $model->id]);

        $modelsOnlyViewer = User::factory()->viewAssetModels()->create();

        $this->actingAsForApi($modelsOnlyViewer)
            ->getJson(route('api.order-items.index', ['asset_model_id' => $model->id]))
            ->assertForbidden();
    }

    public function test_user_with_both_models_view_and_assets_view_can_list_order_items_for_a_model(): void
    {
        $model = AssetModel::factory()->create();
        Asset::factory()->count(2)->create(['model_id' => $model->id]);

        $dualViewer = User::factory()->viewAssetModels()->viewAssets()->create();

        $this->actingAsForApi($dualViewer)
            ->getJson(route('api.order-items.index', ['asset_model_id' => $model->id]))
            ->assertOk();
    }

    public function test_user_with_neither_permission_cannot_list_order_items_for_a_model(): void
    {
        $model = AssetModel::factory()->create();

        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.order-items.index', ['asset_model_id' => $model->id]))
            ->assertForbidden();
    }
}
