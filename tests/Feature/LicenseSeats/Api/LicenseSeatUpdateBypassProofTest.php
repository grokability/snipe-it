<?php

namespace Tests\Feature\LicenseSeats\Api;

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-q4qx-774q-qchq. The `PATCH
 * /api/v1/licenses/{license}/seats/{seat}` path previously let a
 * `licenses.checkout`-only actor bypass four restrictions that the
 * `POST /checkout` sibling enforces: the `licenses.checkin` gate on
 * displacement, the `license.reassignable=false` block, the
 * `License::isInactive()` block, and the "assigned_to and asset_id
 * are mutually exclusive" invariant.
 */
class LicenseSeatUpdateBypassProofTest extends TestCase
{
    public function test_checkout_only_user_cannot_displace_occupied_seat_without_checkin_permission(): void
    {
        $actor = User::factory()->state(fn () => [
            'permissions' => json_encode([
                'licenses.checkout' => '1',
                'licenses.checkin' => '-1',
            ]),
        ])->create();

        $originalHolder = User::factory()->create();
        $newHolder = User::factory()->create();

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => true,
            'expiration_date' => null,
            'termination_date' => null,
        ]);
        $seat = $license->licenseseats()->firstOrFail();
        $seat->assigned_to = $originalHolder->id;
        $seat->save();

        $acceptance = CheckoutAcceptance::factory()
            ->withoutActionLog()
            ->forLicenseSeat()
            ->pending()
            ->create([
                'checkoutable_id' => $seat->id,
                'assigned_to_id' => $originalHolder->id,
            ]);

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'assigned_to' => $newHolder->id,
                'notes' => 'attempted displacement',
            ])
            ->assertForbidden();

        $seat->refresh();
        $this->assertSame($originalHolder->id, (int) $seat->assigned_to, 'A checkout-only actor must not be able to overwrite assigned_to on an occupied seat.');
        $this->assertNull($acceptance->fresh()->deleted_at, 'The displaced holder\'s pending acceptance must stay open when the displacement is rejected.');
    }

    public function test_patch_rejects_reassignment_of_occupied_seat_on_non_reassignable_license(): void
    {
        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->create();
        $originalHolder = User::factory()->create();
        $newHolder = User::factory()->create();

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => false,
            'expiration_date' => null,
            'termination_date' => null,
        ]);
        $seat = $license->licenseseats()->firstOrFail();
        $seat->assigned_to = $originalHolder->id;
        $seat->unreassignable_seat = false;
        $seat->save();

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'assigned_to' => $newHolder->id,
            ])
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertSame($originalHolder->id, (int) $seat->fresh()->assigned_to, 'Non-reassignable licenses must not allow PATCH-based seat transfers.');
    }

    public function test_patch_rejects_assignment_on_expired_license(): void
    {
        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->create();
        $target = User::factory()->create();

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => true,
            'expiration_date' => now()->subDay()->format('Y-m-d'),
            'termination_date' => null,
        ]);
        $this->assertTrue($license->isInactive());
        $seat = $license->licenseseats()->firstOrFail();

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'assigned_to' => $target->id,
            ])
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNull($seat->fresh()->assigned_to);
    }

    public function test_patch_rejects_assignment_on_terminated_license(): void
    {
        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->create();
        $target = User::factory()->create();

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => true,
            'expiration_date' => null,
            'termination_date' => now()->subDay()->format('Y-m-d'),
        ]);
        $this->assertTrue($license->isInactive());
        $seat = $license->licenseseats()->firstOrFail();

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'assigned_to' => $target->id,
            ])
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNull($seat->fresh()->assigned_to);
    }

    public function test_patch_asset_id_clears_stale_assigned_to_user(): void
    {
        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->create();
        $originalHolder = User::factory()->create();
        $unassignedAsset = Asset::factory()->create([
            'assigned_to' => null,
            'assigned_type' => null,
        ]);

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => true,
            'expiration_date' => null,
            'termination_date' => null,
        ]);
        $seat = $license->licenseseats()->firstOrFail();
        $seat->assigned_to = $originalHolder->id;
        $seat->asset_id = null;
        $seat->save();

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'asset_id' => $unassignedAsset->id,
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $seat->refresh();
        $this->assertSame($unassignedAsset->id, (int) $seat->asset_id);
        $this->assertNull($seat->assigned_to, 'A PATCH that sets asset_id must clear the stale assigned_to so the seat ends up pointing at only one target.');
    }

    public function test_reassignment_with_checkin_perm_on_reassignable_license_succeeds_and_logs_checkin(): void
    {
        // Positive counter-case: a caller who legitimately holds both
        // permissions and is working with a reassignable license should
        // still be able to transfer an occupied seat. The displaced
        // holder's pending acceptance must be cleaned up and a checkin
        // log must be written, matching the POST /checkout displacement
        // behavior.
        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->create();
        $originalHolder = User::factory()->create();
        $newHolder = User::factory()->create();

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => true,
            'expiration_date' => null,
            'termination_date' => null,
        ]);
        $seat = $license->licenseseats()->firstOrFail();
        $seat->assigned_to = $originalHolder->id;
        $seat->save();

        $acceptance = CheckoutAcceptance::factory()
            ->withoutActionLog()
            ->forLicenseSeat()
            ->pending()
            ->create([
                'checkoutable_id' => $seat->id,
                'assigned_to_id' => $originalHolder->id,
            ]);

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'assigned_to' => $newHolder->id,
                'notes' => 'legitimate reassignment',
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $seat->refresh();
        $this->assertSame($newHolder->id, (int) $seat->assigned_to);

        $this->assertDatabaseHas('action_logs', [
            'action_type' => 'checkin from',
            'item_type' => License::class,
            'item_id' => $license->id,
            'target_type' => User::class,
            'target_id' => $originalHolder->id,
        ]);
        $this->assertNotNull($acceptance->fresh()->deleted_at, 'The displaced holder\'s pending acceptance must be deleted on successful reassignment.');
    }

    public function test_pure_checkin_with_checkin_perm_still_works(): void
    {
        // Positive counter-case: clearing the seat (pure checkin) still
        // succeeds when the caller holds licenses.checkin, regardless of
        // whether the license is reassignable.
        $actor = User::factory()->checkoutLicenses()->checkinLicenses()->create();
        $originalHolder = User::factory()->create();

        $license = License::factory()->create([
            'seats' => 1,
            'reassignable' => false,
            'expiration_date' => null,
            'termination_date' => null,
        ]);
        $seat = $license->licenseseats()->firstOrFail();
        $seat->assigned_to = $originalHolder->id;
        $seat->save();

        $this->actingAsForApi($actor)
            ->patchJson($this->seatUpdateRoute($seat), [
                'assigned_to' => null,
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $seat->refresh();
        $this->assertNull($seat->assigned_to);
        $this->assertTrue((bool) $seat->unreassignable_seat, 'Pure checkin on a non-reassignable license must mark the seat as unreassignable.');
    }

    private function seatUpdateRoute(LicenseSeat $seat): string
    {
        return route('api.licenses.seats.update', [$seat->license_id, $seat->id]);
    }
}
