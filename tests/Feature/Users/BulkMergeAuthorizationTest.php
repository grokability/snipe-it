<?php

namespace Tests\Feature\Users;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Consumable;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;

beforeEach(function () {
    $this->sourceUser = User::factory()->create(['first_name' => 'Source', 'last_name' => 'User']);
    $this->targetUser = User::factory()->create(['first_name' => 'Target', 'last_name' => 'User']);
});

function postMergeAs(User $actor, User $source, User $target): \Illuminate\Testing\TestResponse
{
    return test()->actingAs($actor)->post(route('users.merge.save'), [
        'merge_into_id' => $target->id,
        'ids_to_merge' => [$source->id],
        'bulk_actions' => 'merge',
    ]);
}

test('an asset with a license seat attached does NOT require license perms (the seat follows the asset)', function () {
    // Admin > Groups permission help text and the normal checkout
    // flow both state that a license seat attached to an asset is
    // transferred with the asset, without a separate license
    // checkout grant. Merge must enforce the same semantic.
    $license = License::factory()->create(['name' => 'LIC-ATTACHED-01']);
    $asset = Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-ATTACHED-01']);
    LicenseSeat::factory()->for($license)->create([
        'assigned_to' => $this->sourceUser->id,
        'asset_id' => $asset->id,
    ]);

    $actor = User::factory()->deleteUsers()->checkinAssets()->checkoutAssets()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-ATTACHED-01',
        'assigned_to' => $this->targetUser->id,
    ]);
    $this->assertDatabaseHas('license_seats', [
        'license_id' => $license->id,
        'asset_id' => $asset->id,
        'assigned_to' => $this->targetUser->id,
    ]);
});

test('users.delete alone cannot merge a source that holds assets', function () {
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-01']);
    $actor = User::factory()->deleteUsers()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-01',
        'assigned_to' => $this->sourceUser->id,
    ]);
    $this->assertNull($this->sourceUser->fresh()->deleted_at);
});

test('users.delete + assets.checkin only (no checkout) cannot merge an asset-holding source', function () {
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-02']);
    $actor = User::factory()->deleteUsers()->checkinAssets()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-02',
        'assigned_to' => $this->sourceUser->id,
    ]);
});

test('users.delete + assets.checkout only (no checkin) cannot merge an asset-holding source', function () {
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-03']);
    $actor = User::factory()->deleteUsers()->checkoutAssets()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-03',
        'assigned_to' => $this->sourceUser->id,
    ]);
});

test('users.delete + full asset checkin/checkout can merge an asset-holding source', function () {
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-04']);
    $actor = User::factory()->deleteUsers()->checkinAssets()->checkoutAssets()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-04',
        'assigned_to' => $this->targetUser->id,
    ]);
});

test('users.delete alone cannot merge a source that holds license seats', function () {
    $license = License::factory()->create(['name' => 'LIC-01']);
    LicenseSeat::factory()->for($license)->create(['assigned_to' => $this->sourceUser->id]);
    $actor = User::factory()->deleteUsers()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
    $this->assertDatabaseHas('license_seats', [
        'license_id' => $license->id,
        'assigned_to' => $this->sourceUser->id,
    ]);
});

test('users.delete + full license checkin/checkout can merge a license-holding source', function () {
    $license = License::factory()->create(['name' => 'LIC-02']);
    LicenseSeat::factory()->for($license)->create(['assigned_to' => $this->sourceUser->id]);
    $actor = User::factory()->deleteUsers()->checkinLicenses()->checkoutLicenses()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('license_seats', [
        'license_id' => $license->id,
        'assigned_to' => $this->targetUser->id,
    ]);
});

test('users.delete alone cannot merge a source that holds accessory checkouts', function () {
    Accessory::factory()->checkedOutToUser($this->sourceUser)->create(['name' => 'ACC-01']);
    $actor = User::factory()->deleteUsers()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
});

test('users.delete + full accessory checkin/checkout can merge an accessory-holding source', function () {
    Accessory::factory()->checkedOutToUser($this->sourceUser)->create(['name' => 'ACC-02']);
    $actor = User::factory()->deleteUsers()->checkinAccessories()->checkoutAccessories()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
});

test('users.delete alone cannot merge a source that holds consumables', function () {
    Consumable::factory()->checkedOutToUser($this->sourceUser)->create(['name' => 'CONS-01']);
    $actor = User::factory()->deleteUsers()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
});

test('users.delete + full consumable checkin/checkout can merge a consumable-holding source', function () {
    Consumable::factory()->checkedOutToUser($this->sourceUser)->create(['name' => 'CONS-02']);
    $actor = User::factory()->deleteUsers()->checkinConsumables()->checkoutConsumables()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
});

test('users.delete alone can still merge an item-less source', function () {
    // The per-item gate must only apply when the source actually
    // holds items of that class. Users with nothing checked out can
    // still be merged under just `users.delete`, which preserves
    // the help-desk workflow of merging empty duplicate accounts.
    $actor = User::factory()->deleteUsers()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
    $this->assertNotNull($this->sourceUser->fresh()->deleted_at);
});

test('superuser can merge any source regardless of item mix', function () {
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-SUPER-01']);
    $license = License::factory()->create(['name' => 'LIC-SUPER-01']);
    LicenseSeat::factory()->for($license)->create(['assigned_to' => $this->sourceUser->id]);

    $actor = User::factory()->superuser()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('success');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-SUPER-01',
        'assigned_to' => $this->targetUser->id,
    ]);
    $this->assertDatabaseHas('license_seats', [
        'license_id' => $license->id,
        'assigned_to' => $this->targetUser->id,
    ]);
});

test('missing one item-class permission in a mixed-item source refuses the whole merge', function () {
    // The gate aborts on the first missing permission. Confirm that
    // a mixed-item source (asset + license) is refused when the
    // caller holds the asset perms but not the license perms.
    Asset::factory()->assignedToUser($this->sourceUser)->create(['asset_tag' => 'ASSET-MIX-01']);
    $license = License::factory()->create(['name' => 'LIC-MIX-01']);
    LicenseSeat::factory()->for($license)->create(['assigned_to' => $this->sourceUser->id]);

    $actor = User::factory()->deleteUsers()->checkinAssets()->checkoutAssets()->create();

    $response = postMergeAs($actor, $this->sourceUser, $this->targetUser);

    $response->assertSessionHas('error');
    $this->assertDatabaseHas('assets', [
        'asset_tag' => 'ASSET-MIX-01',
        'assigned_to' => $this->sourceUser->id,
    ]);
    $this->assertDatabaseHas('license_seats', [
        'license_id' => $license->id,
        'assigned_to' => $this->sourceUser->id,
    ]);
});
