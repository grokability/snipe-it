<?php

namespace Tests\Feature\Concurrency;

use App\Actions\Locations\DestroyLocationAction;
use App\Actions\Manufacturers\DestroyManufacturerAction;
use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasChildren;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Location;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

class DestroyActionLockTest extends TestCase
{
    public function test_destroy_manufacturer_blocks_when_models_exist(): void
    {
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin);

        $manufacturer = Manufacturer::factory()->create();
        AssetModel::factory()->create(['manufacturer_id' => $manufacturer->id]);

        $this->assertFalse($manufacturer->fresh()->isDeletable());
        $this->expectException(ItemStillHasAssetModels::class);
        DestroyManufacturerAction::run($manufacturer);
    }

    public function test_destroy_location_blocks_when_archived_asset_references_location(): void
    {
        $this->settings->set(['show_archived_in_list' => 0]);

        $location = Location::factory()->create();
        $archived = Statuslabel::factory()->archived()->create();
        Asset::factory()->create([
            'location_id' => $location->id,
            'status_id' => $archived->id,
        ]);

        $this->expectException(ItemStillHasChildren::class);
        DestroyLocationAction::run($location);
    }
}
