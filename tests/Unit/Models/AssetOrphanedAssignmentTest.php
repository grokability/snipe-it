<?php

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;

test('has orphaned assignment returns true when assigned to set but type missing', function () {
    $asset = Asset::factory()->create();
    $asset->assigned_to = 999;
    $asset->assigned_type = null;
    $asset->forceSave();

    $asset->refresh();

    expect($asset->hasOrphanedAssignment())->toBeTrue();
});

test('has orphaned assignment returns true when assigned target hard deleted', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->create();
    $asset->assigned_to = $user->id;
    $asset->assigned_type = User::class;
    $asset->save();

    // Hard delete the user
    $user->forceDelete();

    $asset->refresh();
    expect($asset->hasOrphanedAssignment())->toBeTrue();
});

test('has orphaned assignment returns false when properly assigned', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->create();
    $asset->assigned_to = $user->id;
    $asset->assigned_type = User::class;
    $asset->save();

    expect($asset->hasOrphanedAssignment())->toBeFalse();
});

test('has orphaned assignment returns false when not assigned', function () {
    $asset = Asset::factory()->create();
    $asset->assigned_to = null;
    $asset->assigned_type = null;
    $asset->save();

    expect($asset->hasOrphanedAssignment())->toBeFalse();
});

test('has orphaned assignment returns false when assigned to location', function () {
    $location = Location::factory()->create();
    $asset = Asset::factory()->create();
    $asset->assigned_to = $location->id;
    $asset->assigned_type = Location::class;
    $asset->save();

    expect($asset->hasOrphanedAssignment())->toBeFalse();
});

test('has orphaned assignment returns true when assigned to hard deleted location', function () {
    $location = Location::factory()->create();
    $asset = Asset::factory()->create();
    $asset->assigned_to = $location->id;
    $asset->assigned_type = Location::class;
    $asset->save();

    // Hard delete the location
    $location->forceDelete();

    $asset->refresh();
    expect($asset->hasOrphanedAssignment())->toBeTrue();
});

test('has orphaned assignment returns false when assigned to soft deleted user', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->create();
    $asset->assigned_to = $user->id;
    $asset->assigned_type = User::class;
    $asset->save();

    // Soft delete the user (not hard delete)
    $user->delete();

    $asset->refresh();

    // Should still be false because withTrashed() loads soft-deleted records
    expect($asset->hasOrphanedAssignment())->toBeFalse();
});
