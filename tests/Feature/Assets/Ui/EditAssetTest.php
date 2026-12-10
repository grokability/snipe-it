<?php

namespace Tests\Feature\Assets\Ui;

use App\Events\CheckoutableCheckedIn;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Location;
use App\Models\StatusLabel;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class EditAssetTest extends TestCase
{
    public function test_permission_required_to_view_edit_asset_page()
    {
        $asset = Asset::factory()->create();
        $this->actingAs(User::factory()->create())
            ->get(route('hardware.edit', $asset))
            ->assertForbidden();
    }

    public function test_page_can_be_accessed(): void
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->editAssets()->create();
        $response = $this->actingAs($user)->get(route('hardware.edit', $asset));
        $response->assertStatus(200);
    }

    public function test_asset_edit_post_is_redirected_if_redirect_selection_is_index()
    {
        $asset = Asset::factory()->assignedToUser()->create();

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->from(route('hardware.edit', $asset))
            ->put(route('hardware.update', $asset),
                [
                    'redirect_option' => 'index',
                    'name' => 'New name',
                    'asset_tags' => 'New Asset Tag',
                    'status_id' => StatusLabel::factory()->create()->id,
                    'model_id' => AssetModel::factory()->create()->id,
                ])
            ->assertStatus(302)
            ->assertRedirect(route('hardware.index'));
        $this->assertDatabaseHas('assets', ['asset_tag' => 'New Asset Tag']);
    }

    public function test_asset_edit_post_is_redirected_if_redirect_selection_is_item()
    {
        $asset = Asset::factory()->create();

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->from(route('hardware.edit', $asset))
            ->put(route('hardware.update', $asset), [
                'redirect_option' => 'item',
                'name' => 'New name',
                'asset_tags' => 'New Asset Tag',
                'status_id' => StatusLabel::factory()->create()->id,
                'model_id' => AssetModel::factory()->create()->id,
            ])
            ->assertStatus(302)
            ->assertRedirect(route('hardware.show', $asset));

        $this->assertDatabaseHas('assets', ['asset_tag' => 'New Asset Tag']);
    }

    public function test_new_checkin_is_logged_if_status_changed_to_undeployable()
    {
        Event::fake([CheckoutableCheckedIn::class]);

        $user = User::factory()->create();
        $deployable_status = StatusLabel::factory()->rtd()->create();
        $achived_status = StatusLabel::factory()->archived()->create();
        $asset = Asset::factory()->assignedToUser($user)->create([
            'status_id' => $deployable_status->id,
            'last_checkin' => null,
        ]);
        $this->assertTrue($asset->assignedTo->is($user));

        $currentTimestamp = now();

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->from(route('hardware.edit', $asset))
            ->put(route('hardware.update', $asset), [
                'status_id' => $achived_status->id,
                'model_id' => $asset->model_id,
                'asset_tags' => $asset->asset_tag,
            ],
            )
            ->assertStatus(302);
        // ->assertRedirect(route('hardware.show', ['hardware' => $asset->id]));;

        // $asset->refresh();
        $asset = Asset::find($asset->id);
        $this->assertNull($asset->assigned_to);
        $this->assertNull($asset->assigned_type);
        $this->assertEquals($achived_status->id, $asset->status_id);
        $this->assertNotNull($asset->last_checkin);

        Event::assertDispatched(function (CheckoutableCheckedIn $event) use ($currentTimestamp) {
            return (int) Carbon::parse($event->action_date)->diffInSeconds($currentTimestamp, true) < 2;
        }, 1);
    }

    public function test_status_checkin_event_observes_the_saved_asset_and_log(): void
    {
        Mail::fake();
        Notification::fake();
        $asset = Asset::factory()->assignedToUser()->create([
            'status_id' => StatusLabel::factory()->rtd()->create()->id,
        ]);
        $archivedStatus = StatusLabel::factory()->archived()->create();
        $observedStates = [];
        Event::listen(CheckoutableCheckedIn::class, function (CheckoutableCheckedIn $event) use ($asset, &$observedStates): void {
            if ($event->checkoutable->is($asset)) {
                $observedStates[] = [
                    'assigned_to' => $asset->fresh()->assigned_to,
                    'checkin_logged' => $asset->assetlog()->where('action_type', 'checkin from')->exists(),
                ];
            }
        });

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->put(route('hardware.update', $asset), [
                'status_id' => $archivedStatus->id,
                'model_id' => $asset->model_id,
                'asset_tags' => $asset->asset_tag,
            ])
            ->assertRedirect();

        $this->assertSame([['assigned_to' => null, 'checkin_logged' => true]], $observedStates);
    }

    public function test_invalid_status_update_does_not_dispatch_a_checkin_event(): void
    {
        Event::fake([CheckoutableCheckedIn::class]);
        $user = User::factory()->create();
        $deployableStatus = StatusLabel::factory()->rtd()->create();
        $asset = Asset::factory()->assignedToUser($user)->create(['status_id' => $deployableStatus->id]);
        $otherAsset = Asset::factory()->create();

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->put(route('hardware.update', $asset), [
                'status_id' => StatusLabel::factory()->archived()->create()->id,
                'model_id' => $asset->model_id,
                'asset_tags' => $otherAsset->asset_tag,
            ])
            ->assertSessionHasErrors('asset_tag');

        $this->assertSame($user->id, $asset->fresh()->assigned_to);
        $this->assertSame($deployableStatus->id, $asset->fresh()->status_id);
        $this->assertHasTheseActionLogs($asset, ['create']);
        Event::assertNotDispatched(CheckoutableCheckedIn::class);
    }

    public function test_current_location_is_not_updated_on_edit()
    {
        $defaultLocation = Location::factory()->create();
        $currentLocation = Location::factory()->create();
        $asset = Asset::factory()->create([
            'location_id' => $currentLocation->id,
            'rtd_location_id' => $defaultLocation->id,
        ]);

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->put(route('hardware.update', $asset), [
                'redirect_option' => 'item',
                'name' => 'New name',
                'asset_tags' => 'New Asset Tag',
                'status_id' => $asset->status_id,
                'model_id' => $asset->model_id,
            ]);

        $asset->refresh();
        $this->assertEquals('New name', $asset->name);
        $this->assertEquals($currentLocation->id, $asset->location_id);
    }

    public function test_handles_model_being_deleted()
    {
        $this->withoutExceptionHandling();

        $newStatus = StatusLabel::factory()->create();

        $asset = Asset::factory()->create();

        $asset->model()->forceDelete();

        $this->actingAs(User::factory()->viewAssets()->editAssets()->create())
            ->from(route('hardware.edit', $asset))
            ->put(route('hardware.update', $asset), [
                'redirect_option' => 'index',
                'purchase_date' => '2025-08-30',
                'name' => 'New name',
                'asset_tags' => 'New Asset Tag',
                'status_id' => $newStatus->id,
                // triggers potential issue in AssetObserver's saving method
                'model_id' => AssetModel::factory()->create()->id,
            ]);

        $this->assertDatabaseHas('assets', [
            'id' => $asset->id,
            'status_id' => $newStatus->id,
        ]);
    }
}
