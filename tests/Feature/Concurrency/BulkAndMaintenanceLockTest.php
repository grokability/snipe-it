<?php

namespace Tests\Feature\Concurrency;

use App\Mcp\Tools\CompleteMaintenanceTool;
use App\Models\Asset;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\User;
use Laravel\Mcp\Request as McpRequest;
use Tests\TestCase;

class BulkAndMaintenanceLockTest extends TestCase
{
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
