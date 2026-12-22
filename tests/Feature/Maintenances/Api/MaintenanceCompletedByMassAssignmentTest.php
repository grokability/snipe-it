<?php

namespace Tests\Feature\Maintenances\Api;

use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\User;
use Tests\TestCase;

/**
 * PATCH /api/v1/maintenances/{id} previously filled the model from
 * request input while excluding only asset_id, item_id, and item_type.
 * completed_by passed through, letting a user with assets.edit forge
 * the completion attribution on a maintenance they can update
 * (CWE-915). The fix adds completed_by to the exclusion list so the
 * attribution column can only be written by the dedicated complete()
 * action which sets it from the authenticated user.
 */
class MaintenanceCompletedByMassAssignmentTest extends TestCase
{
    public function test_patch_cannot_set_completed_by_to_another_user()
    {
        $editor = User::factory()->editAssets()->create();
        $otherAdmin = User::factory()->superuser()->create();

        $asset = Asset::factory()->create();
        $maintenance = Maintenance::factory()->create([
            'asset_id' => $asset->id,
            'completed_by' => null,
        ]);

        $this->actingAsForApi($editor)
            ->patchJson(route('api.maintenances.update', $maintenance->id), [
                'completed_by' => $otherAdmin->id,
            ]);

        $maintenance->refresh();

        $this->assertNull(
            $maintenance->completed_by,
            'completed_by must stay null when it was null before. The update endpoint must not accept a client-supplied value for this attribution column.'
        );
    }

    public function test_patch_does_not_overwrite_existing_completed_by()
    {
        $editor = User::factory()->editAssets()->create();
        $existingCompleter = User::factory()->superuser()->create();
        $otherAdmin = User::factory()->superuser()->create();

        $asset = Asset::factory()->create();
        $maintenance = Maintenance::factory()->create([
            'asset_id' => $asset->id,
            'completed_by' => $existingCompleter->id,
        ]);

        $this->actingAsForApi($editor)
            ->patchJson(route('api.maintenances.update', $maintenance->id), [
                'completed_by' => $otherAdmin->id,
                'notes' => 'editing other legitimate fields',
            ]);

        $maintenance->refresh();

        $this->assertSame(
            $existingCompleter->id,
            $maintenance->completed_by,
            'An existing completed_by must survive a PATCH that attempts to overwrite it. The dedicated complete() action is the only legitimate writer.'
        );
    }

    public function test_patch_cannot_set_completed_at()
    {
        // completed_at partners with completed_by. If one is mass-assignable
        // but not the other, a caller can forge a completion date without
        // attribution (or with the wrong attribution) and skip the
        // completion action log entirely.
        $editor = User::factory()->editAssets()->create();
        $asset = Asset::factory()->create();
        $maintenance = Maintenance::factory()->create([
            'asset_id' => $asset->id,
            'completed_at' => null,
            'completed_by' => null,
        ]);

        $this->actingAsForApi($editor)
            ->patchJson(route('api.maintenances.update', $maintenance->id), [
                'completed_at' => '2020-01-01 00:00:00',
            ]);

        $maintenance->refresh();

        $this->assertNull($maintenance->completed_at);
        $this->assertNull($maintenance->completed_by);
    }

    public function test_patch_does_not_overwrite_existing_completed_at()
    {
        $editor = User::factory()->editAssets()->create();
        $asset = Asset::factory()->create();
        $existingCompletedAt = '2026-01-15 12:00:00';
        $maintenance = Maintenance::factory()->create([
            'asset_id' => $asset->id,
            'start_date' => '2026-01-01 00:00:00',
            'completed_at' => $existingCompletedAt,
            'completed_by' => User::factory()->superuser()->create()->id,
        ]);

        $this->actingAsForApi($editor)
            ->patchJson(route('api.maintenances.update', $maintenance->id), [
                'completed_at' => '2020-01-01 00:00:00',
                'notes' => 'editing other legitimate fields',
            ]);

        $maintenance->refresh();

        $this->assertSame($existingCompletedAt, $maintenance->completed_at->toDateTimeString());
    }

    public function test_create_cannot_set_completed_by_or_completed_at()
    {
        // The create path accepts the full maintenance payload. If the
        // completion columns pass through fill(), an editor can mint
        // a maintenance that looks like someone else already closed it
        // out, bypassing the complete() action log.
        $editor = User::factory()->editAssets()->create();
        $otherAdmin = User::factory()->superuser()->create();
        $asset = Asset::factory()->create();

        $response = $this->actingAsForApi($editor)
            ->postJson(route('api.maintenances.store'), [
                'asset_id' => $asset->id,
                'name' => 'Forged completion attempt',
                'maintenance_type_id' => MaintenanceType::factory()->create()->id,
                'start_date' => '2026-12-01 00:00:00',
                'is_warranty' => 0,
                'completed_by' => $otherAdmin->id,
                'completed_at' => '2026-12-01 09:00:00',
            ])->assertOk();

        $maintenance = Maintenance::where('name', 'Forged completion attempt')->sole();

        $this->assertNull($maintenance->completed_by);
        $this->assertNull($maintenance->completed_at);
    }
}
