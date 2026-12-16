<?php

/**
 * Verifies the JS-visible flag that drives the bulk-delete checkbox on the
 * accessories index. The bootstrap-table `checkboxEnabledFormatter` reads
 * `available_actions.bulk_selectable.delete` and disables the row's checkbox
 * when every entry there is false. An accessory that has any active checkout
 * must therefore report `bulk_selectable.delete === false`; a clean accessory
 * must report `true`.
 */

namespace Tests\Feature\Accessories\Api;

use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\User;

test('clean accessory is bulk selectable', function () {
    $accessory = Accessory::factory()->create();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->getJson(route('api.accessories.show', $accessory))
        ->assertOk()
        ->assertJsonPath('available_actions.bulk_selectable.delete', true);
});

test('checked out accessory is not bulk selectable', function () {
    $accessory = Accessory::factory()->create();
    AccessoryCheckout::factory()->create(['accessory_id' => $accessory->id]);

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->getJson(route('api.accessories.show', $accessory))
        ->assertOk()
        ->assertJsonPath('available_actions.bulk_selectable.delete', false);
});
