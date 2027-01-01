<?php

namespace Tests\Feature\LicenseSeats\Api;

use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class LicenseSeatsIndexTest extends TestCase
{
    public function test_seats_with_identical_updated_at_are_ordered_by_id()
    {
        $license = License::factory()->create(['seats' => 5]);

        LicenseSeat::where('license_id', $license->id)->update(['updated_at' => '2024-01-01 00:00:00']);

        $expectedIds = $license->licenseseats()->pluck('id')->sortDesc()->values()->all();

        $response = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.licenses.seats.index', $license))
            ->assertOk();

        $this->assertSame($expectedIds, collect($response->json('rows'))->pluck('id')->all());
    }

    #[TestWith(['first_last', 'asc', ['Alice Zephyr', 'Zoe Adams']], 'first name ascending')]
    #[TestWith(['first_last', 'desc', ['Zoe Adams', 'Alice Zephyr']], 'first name descending')]
    #[TestWith(['last_first', 'asc', ['Adams Zoe', 'Zephyr Alice']], 'last name ascending')]
    public function test_sorts_by_assigned_user_name_before_paginating(string $format, string $order, array $expectedNames): void
    {
        $this->settings->set(['name_display_format' => $format]);
        $license = License::factory()->create(['seats' => 4]);
        [$missingUserSeat, $zoeSeat, $aliceSeat] = $license->licenseseats()->orderBy('id')->get();
        $zoe = User::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Adams', 'display_name' => 'A different name']);
        $alice = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zephyr']);
        $zoeSeat->update(['assigned_to' => $zoe->id]);
        $aliceSeat->update(['assigned_to' => $alice->id]);
        $missingUserSeat->update(['assigned_to' => $alice->id + 1000]);

        $response = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.licenses.seats.index', [
                $license, 'sort' => 'assigned_user', 'status' => 'assigned', 'order' => $order, 'limit' => 2,
            ]));

        $response->assertOk()
            ->assertJsonPath('total', 3)
            ->assertJsonCount(2, 'rows')
            ->assertJsonPath('rows.0.assigned_user.name', $expectedNames[0])
            ->assertJsonPath('rows.1.assigned_user.name', $expectedNames[1]);
    }

    public function test_sorts_by_the_display_names_shown_to_a_license_only_viewer(): void
    {
        $this->settings->set(['name_display_format' => 'last_first']);
        $license = License::factory()->create(['seats' => 3]);
        [$aliceSeat, $zoeSeat, $morganSeat] = $license->licenseseats()->orderBy('id')->get();
        $zoe = User::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Adams', 'display_name' => 'Abby']);
        $alice = User::factory()->create(['first_name' => 'Alice', 'last_name' => 'Zephyr', 'display_name' => 'Zed']);
        $morgan = User::factory()->create(['first_name' => 'Morgan', 'last_name' => null, 'display_name' => null]);
        $zoeSeat->update(['assigned_to' => $zoe->id]);
        $aliceSeat->update(['assigned_to' => $alice->id]);
        $morganSeat->update(['assigned_to' => $morgan->id]);
        $viewer = User::factory()->viewLicenses()->create();

        $response = $this->actingAsForApi($viewer)
            ->getJson(route('api.licenses.seats.index', [$license, 'sort' => 'assigned_user', 'order' => 'asc']));

        $response->assertOk()
            ->assertJsonPath('rows.0.assigned_user.name', 'Abby')
            ->assertJsonPath('rows.1.assigned_user.name', 'Morgan')
            ->assertJsonPath('rows.2.assigned_user.name', 'Zed');
    }
}
