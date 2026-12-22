<?php

namespace Tests\Unit\Models;

use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('has orphaned assignment returns true when assigned to set but type missing', function () {
    $asset = Asset::factory()->create();

    // Raw write to simulate historical data corruption. The Asset
    // model's NormalizesPolymorphicAssignee mutator prevents new
    // writes from producing this half-cleared shape, but rows
    // already in this state from pre-fix code paths are what
    // hasOrphanedAssignment() is designed to detect.
    DB::table('assets')
        ->where('id', $asset->id)
        ->update(['assigned_to' => 999, 'assigned_type' => null]);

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
