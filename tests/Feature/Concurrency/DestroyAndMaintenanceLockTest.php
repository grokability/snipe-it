<?php

namespace Tests\Feature\Concurrency;

use App\Actions\Locations\DestroyLocationAction;
use App\Actions\Manufacturers\DestroyManufacturerAction;
use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasChildren;
use App\Mcp\Tools\CompleteMaintenanceTool;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\User;
use Laravel\Mcp\Request as McpRequest;
use Tests\TestCase;

class DestroyAndMaintenanceLockTest extends TestCase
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

    public function test_complete_maintenance_tool_rejects_second_completion(): void
    {
        $admin = User::factory()->superuser()->create();
        $asset = Asset::factory()->create();
        $type = MaintenanceType::factory()->create();
        $maintenance = Maintenance::create([
            'item_id' => $asset->id,
            'item_type' => Asset::class,
            'maintenance_type_id' => $type->id,
            'name' => 'Routine Inspection',
            'start_date' => now()->format('Y-m-d'),
            'is_warranty' => false,
        ]);

        $this->actingAs($admin);
        $first = (new CompleteMaintenanceTool)->handle(new McpRequest(['id' => $maintenance->id]));
        $this->assertFalse($first->responses()->first()->isError());

        $second = (new CompleteMaintenanceTool)->handle(new McpRequest(['id' => $maintenance->id]));
        $this->assertTrue($second->responses()->first()->isError());
    }

    public function test_bulk_license_destroy_refuses_assigned_seats_and_deletes_unassigned(): void
    {
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin);

        $assignedLicense = License::factory()->create(['seats' => 1]);
        $assignee = User::factory()->create();
        LicenseSeat::where('license_id', $assignedLicense->id)->firstOrFail()->update([
            'assigned_to' => $assignee->id,
        ]);

        $freeLicense = License::factory()->create(['seats' => 1]);

        $this->post(route('licenses.bulk.delete'), [
            'ids' => [$assignedLicense->id, $freeLicense->id],
            'bulk_actions' => 'delete',
        ])->assertRedirect();

        $this->assertSoftDeleted('licenses', ['id' => $freeLicense->id]);
        $this->assertDatabaseHas('licenses', ['id' => $assignedLicense->id, 'deleted_at' => null]);
    }

    public function test_bulk_maintenance_types_destroy_ignores_non_array_ids_and_deletes_unused(): void
    {
        $admin = User::factory()->superuser()->create();
        $this->actingAs($admin);

        $this->post(route('maintenance-types.bulk.delete'), [
            'ids' => 'not-an-array',
        ])->assertRedirect();

        $unused = MaintenanceType::factory()->create();
        $this->post(route('maintenance-types.bulk.delete'), [
            'ids' => [$unused->id],
        ])->assertRedirect();

        $this->assertSoftDeleted('maintenance_types', ['id' => $unused->id]);
    }
}
