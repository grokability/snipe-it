<?php

namespace Tests\Feature\PredefinedKits\Ui;

use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\PredefinedKit;
use App\Models\User;
use Tests\TestCase;

/**
 * Kit checkout must consult the same allocatable-seat predicate as
 * direct license checkout. A seat retired via check-in (disabled=true,
 * unreassignable_seat=true, assigned_to=null) is refused by direct
 * license checkout. It must also be refused (or skipped) by the kit
 * path. Previously the kit service pulled candidates through the
 * freeSeats() relation which filtered only on assigned_to / deleted_at
 * / asset_id and ignored the retirement flag, so retired seats were
 * reissued through the kit flow.
 */
class CheckoutKitUnreassignableSeatTest extends TestCase
{
    public function test_kit_checkout_does_not_reissue_a_retired_unreassignable_seat(): void
    {
        $license = License::factory()->create(['seats' => 2, 'reassignable' => true]);
        // One retired seat (direct checkout would refuse it) and one
        // genuinely free seat. The kit asks for one seat.
        LicenseSeat::factory()->for($license)->create([
            'assigned_to' => null,
            'asset_id' => null,
            'unreassignable_seat' => true,
        ]);
        LicenseSeat::factory()->for($license)->create([
            'assigned_to' => null,
            'asset_id' => null,
            'unreassignable_seat' => false,
        ]);

        $kit = PredefinedKit::factory()->create();
        $kit->licenses()->attach($license->id, ['quantity' => 1]);

        $target = User::factory()->create();
        $actor = User::factory()->checkoutAssets()->checkoutLicenses()->create();

        $this->actingAs($actor)
            ->post(route('kits.checkout.store', $kit), ['user_id' => $target->id])
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('license_seats', [
            'license_id' => $license->id,
            'unreassignable_seat' => true,
            'assigned_to' => $target->id,
        ]);

        $this->assertDatabaseHas('license_seats', [
            'license_id' => $license->id,
            'unreassignable_seat' => false,
            'assigned_to' => $target->id,
        ]);
    }

    public function test_kit_checkout_without_an_allocatable_seat_refuses_the_license_line(): void
    {
        // Every seat is retired. Kit checkout asks for one. Nothing is
        // allocatable, so the kit path must report the shortage instead
        // of silently issuing a retired seat. License::created auto-
        // mints $seats rows at creation time, so retire that row too to
        // land in the "no allocatable seats" state.
        $license = License::factory()->create(['seats' => 1, 'reassignable' => true]);
        $license->licenseseats()->update(['unreassignable_seat' => true]);

        $kit = PredefinedKit::factory()->create();
        $kit->licenses()->attach($license->id, ['quantity' => 1]);

        $target = User::factory()->create();
        $actor = User::factory()->checkoutAssets()->checkoutLicenses()->create();

        $this->actingAs($actor)
            ->post(route('kits.checkout.store', $kit), ['user_id' => $target->id]);

        $this->assertDatabaseMissing('license_seats', [
            'license_id' => $license->id,
            'assigned_to' => $target->id,
        ]);
    }
}
