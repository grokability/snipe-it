<?php

use App\Models\Accessory;
use App\Models\Consumable;
use App\Models\PredefinedKit;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Regression coverage for issue #19818.
 *
 * The pivot inserts in PredefinedKitCheckoutService::saveToDb() wrote
 * a `user_id` column that no longer exists on either consumables_users
 * or accessories_checkout (renamed to `created_by`). Checkout of any
 * kit containing a consumable or accessory 500ed with an "Unknown
 * column 'user_id'" error.
 *
 * The accessory path also tripped a MariaDB 1066 "Not unique
 * table/alias" error in getAccessoriesToAdd before even reaching the
 * save step, because $kit->accessories()->with('users') eager-loaded
 * a belongsToMany relation whose pivot and destination tables are
 * both accessories_checkout.
 */
test('kit containing a consumable checks out successfully', function () {
    // The service calls authorize('checkout', Asset::class) in the
    // controller and authorize('checkout', $consumable) in the
    // service, so the actor needs the narrow intersection of asset
    // and consumable checkout rights. Using superuser here would
    // mask policy nuances a non-superuser installation might trip.
    $actor = User::factory()->checkoutAssets()->checkoutConsumables()->create();
    $target = User::factory()->create();

    $consumable = Consumable::factory()->create(['qty' => 5]);

    $kit = PredefinedKit::factory()->create();
    $kit->consumables()->attach($consumable->id, ['quantity' => 1]);

    $this->actingAs($actor)
        ->post(route('kits.checkout.store', $kit), ['user_id' => $target->id])
        ->assertSessionHas('success');

    $pivot = DB::table('consumables_users')
        ->where('consumable_id', $consumable->id)
        ->where('assigned_to', $target->id)
        ->first();

    expect($pivot)->not->toBeNull('A consumables_users row must be written for the target user.');
    expect((int) $pivot->created_by)->toBe($actor->id, 'created_by must hold the acting admin id. The legacy user_id key is gone.');
});

test('kit containing an accessory checks out successfully', function () {
    $actor = User::factory()->checkoutAssets()->checkoutAccessories()->create();
    $target = User::factory()->create();

    $accessory = Accessory::factory()->create(['qty' => 5]);

    $kit = PredefinedKit::factory()->create();
    $kit->accessories()->attach($accessory->id, ['quantity' => 1]);

    $this->actingAs($actor)
        ->post(route('kits.checkout.store', $kit), ['user_id' => $target->id])
        ->assertSessionHas('success');

    $pivot = DB::table('accessories_checkout')
        ->where('accessory_id', $accessory->id)
        ->where('assigned_to', $target->id)
        ->first();

    expect($pivot)->not->toBeNull('An accessories_checkout row must be written for the target user.');
    expect((int) $pivot->created_by)->toBe($actor->id, 'created_by must hold the acting admin id. The legacy user_id key is gone.');
    expect($pivot->assigned_type)->toBe(User::class, 'assigned_type must be set on the pivot so the polymorphic assignedTo relation resolves.');
});
