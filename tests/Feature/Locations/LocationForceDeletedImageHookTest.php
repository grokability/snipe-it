<?php

use App\Models\Location;
use Illuminate\Support\Facades\Storage;

/**
 * Covers Location::booted()'s forceDeleted hook: hard-delete removes the
 * image file on the public disk, soft-delete leaves it so a subsequent
 * restore comes back with the image intact.
 */
test('soft delete preserves image file', function () {
    Storage::fake('public');
    $location = Location::factory()->create(['image' => 'warehouse.png']);
    Storage::disk('public')->put('locations/warehouse.png', 'fake image bytes');

    $location->delete();

    Storage::disk('public')->assertExists('locations/warehouse.png');
});

test('force delete wipes image file', function () {
    Storage::fake('public');
    $location = Location::factory()->create(['image' => 'warehouse.png']);
    Storage::disk('public')->put('locations/warehouse.png', 'fake image bytes');

    $location->forceDelete();

    Storage::disk('public')->assertMissing('locations/warehouse.png');
});
