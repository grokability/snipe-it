<?php

namespace Tests\Feature\Licenses\Api;

use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Tests\TestCase;

class LicenseSeatUpdateCheckinPermissionTest extends TestCase
{
    public function test_seat_update_that_clears_assignment_requires_checkin_permission(): void
    {
        $license = License::factory()->create();
        $assignee = User::factory()->create();
        $seat = LicenseSeat::factory()->for($license)->create([
            'assigned_to' => $assignee->id,
        ]);

        $actor = User::factory()->checkoutLicenses()->viewLicenses()->create();

        $this->actingAsForApi($actor)
            ->patchJson(route('api.licenses.seats.update', ['license' => $license->id, 'seat' => $seat->id]), [
                'assigned_to' => null,
            ])
            ->assertForbidden();

        $seat->refresh();
        $this->assertSame($assignee->id, $seat->assigned_to);
    }

    public function test_seat_update_that_clears_assignment_succeeds_when_checkin_permission_granted(): void
    {
        $license = License::factory()->create();
        $assignee = User::factory()->create();
        $seat = LicenseSeat::factory()->for($license)->create([
            'assigned_to' => $assignee->id,
        ]);

        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->viewLicenses()->create();

        $this->actingAsForApi($actor)
            ->patchJson(route('api.licenses.seats.update', ['license' => $license->id, 'seat' => $seat->id]), [
                'assigned_to' => null,
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $seat->refresh();
        $this->assertNull($seat->assigned_to);
    }

    public function test_seat_update_that_reassigns_an_occupied_seat_requires_checkin_permission(): void
    {
        // Reassigning an occupied seat implicitly checks IN the old license holder, so the caller must hold
        // licenses.checkin even though the HTTP verb looks like a pure update.
        // Pin reassignable so the factory's random boolean does not
        // short-circuit the test through the reassignable=false path.
        $license = License::factory()->create(['reassignable' => true]);
        $oldAssignee = User::factory()->create();
        $newAssignee = User::factory()->create();
        $seat = LicenseSeat::factory()->for($license)->create([
            'assigned_to' => $oldAssignee->id,
        ]);

        $actor = User::factory()->checkoutLicenses()->viewLicenses()->create();

        $this->actingAsForApi($actor)
            ->patchJson(route('api.licenses.seats.update', ['license' => $license->id, 'seat' => $seat->id]), [
                'assigned_to' => $newAssignee->id,
            ])
            ->assertForbidden();

        $seat->refresh();
        $this->assertSame($oldAssignee->id, $seat->assigned_to, 'The occupied seat must not be reassigned when the caller lacks licenses.checkin.');
    }

    public function test_seat_update_that_reassigns_an_occupied_seat_succeeds_when_both_permissions_are_granted(): void
    {
        // Positive counter-case to the above. Same reassignment flow
        // succeeds once the caller holds both licenses.checkout and
        // licenses.checkin. Pin reassignable=true so the factory's
        // random boolean does not route through the reassignable=false
        // rejection path.
        $license = License::factory()->create(['reassignable' => true]);
        $oldAssignee = User::factory()->create();
        $newAssignee = User::factory()->create();
        $seat = LicenseSeat::factory()->for($license)->create([
            'assigned_to' => $oldAssignee->id,
        ]);

        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->viewLicenses()->create();

        $this->actingAsForApi($actor)
            ->patchJson(route('api.licenses.seats.update', ['license' => $license->id, 'seat' => $seat->id]), [
                'assigned_to' => $newAssignee->id,
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $seat->refresh();
        $this->assertSame($newAssignee->id, $seat->assigned_to);
    }
}
