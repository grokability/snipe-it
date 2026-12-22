<?php

namespace Tests\Feature\StorageProxy;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Setting::factory()->create();
    User::factory()->create();

    config(['filesystems.public_s3_proxy' => true]);

    Storage::fake('public');

    // Seed a file inside `models/` so the directory exists on the fake
    // disk but the request target is the directory itself.
    Storage::disk('public')->put('models/laptop.png', 'png-bytes');
});

test('storage-proxy request for a directory path returns 404, not 500', function () {
    // Before the fix, `exists()` returned true for directories (it
    // delegates to Flysystem's `has()`), and then `lastModified()` on
    // a directory threw `UnableToRetrieveMetadata`, bubbling up as a
    // 500. `fileExists()` returns false for directories, so the gate
    // catches it and the request 404s cleanly.
    $this->get('/storage-proxy/models')
        ->assertNotFound();
});

test('storage-proxy request for a top-level directory that exists on the public disk still 404s', function () {
    // Same shape for any directory. These are the shapes customer
    // reports have hit directly: `/storage-proxy/locations`,
    // `/storage-proxy/avatars`, and similar.
    Storage::disk('public')->put('locations/office.jpg', 'jpg-bytes');

    $this->get('/storage-proxy/locations')
        ->assertNotFound();
});

test('storage-proxy still serves actual files inside those directories', function () {
    // Positive regression: the fix must not break legitimate file
    // reads. The nested file path still resolves through fileExists()
    // and streams the content.
    $this->get('/storage-proxy/models/laptop.png')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
});
