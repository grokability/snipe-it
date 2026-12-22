<?php

namespace Tests\Feature\Components\Api;

use App\Models\Asset;
use App\Models\Component;
use App\Models\User;
use Tests\TestCase;

/**
 * Pins the authorization gate on
 * GET /api/v1/components/{component}/assets. Before the fix the
 * endpoint accepted either `components.view` OR `assets.view` via an
 * OR branch, which let an `assets.view`-only caller enumerate a
 * component's assigned assets without the components permission. The
 * nested read must require the same permission as the parent object
 * read (components.view, the gate show() uses).
 */
class GetAssetsAuthorizationTest extends TestCase
{
    public function test_user_without_components_view_cannot_list_a_components_assets()
    {
        $component = Component::factory()->create();
        $asset = Asset::factory()->create();
        $component->assets()->attach($component->id, [
            'component_id' => $component->id,
            'created_at' => now(),
            'assigned_qty' => 1,
            'created_by' => User::factory()->create()->id,
            'asset_id' => $asset->id,
            'note' => null,
        ]);

        $assetsOnlyViewer = User::factory()->viewAssets()->create();

        $this->actingAsForApi($assetsOnlyViewer)
            ->getJson(route('api.components.assets', $component))
            ->assertForbidden();
    }

    public function test_user_with_components_view_can_list_a_components_assets()
    {
        $component = Component::factory()->create();
        $asset = Asset::factory()->create();
        $component->assets()->attach($component->id, [
            'component_id' => $component->id,
            'created_at' => now(),
            'assigned_qty' => 1,
            'created_by' => User::factory()->create()->id,
            'asset_id' => $asset->id,
            'note' => null,
        ]);

        $componentsViewer = User::factory()->viewComponents()->create();

        $this->actingAsForApi($componentsViewer)
            ->getJson(route('api.components.assets', $component))
            ->assertOk();
    }

    public function test_user_with_neither_permission_cannot_list_a_components_assets()
    {
        $component = Component::factory()->create();
        $noPerms = User::factory()->create();

        $this->actingAsForApi($noPerms)
            ->getJson(route('api.components.assets', $component))
            ->assertForbidden();
    }
}
