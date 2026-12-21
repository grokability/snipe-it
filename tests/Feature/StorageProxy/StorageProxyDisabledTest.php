<?php

namespace Tests\Feature\StorageProxy;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Non-S3 installs don't need the proxy. The route stays registered so
 * test setup is uniform, but the controller short-circuits with a 404
 * when `filesystems.public_s3_proxy` is off. That stops scanner hits
 * and stray `/storage-proxy/<directory>` GETs from running the whole
 * proxy middleware stack and tripping Flysystem metadata errors.
 */
beforeEach(function () {
    Setting::factory()->create();
    User::factory()->create();

    // Explicitly off. Overrides whatever the host env has set.
    config(['filesystems.public_s3_proxy' => false]);

    Storage::fake('public');
    Storage::disk('public')->put('avatars/user-42.png', 'public-asset-bytes');
});

test('storage-proxy returns 404 when PUBLIC_S3_PROXY is off, even for a file that exists', function () {
    $this->get('/storage-proxy/avatars/user-42.png')
        ->assertNotFound();
});

test('storage-proxy returns 404 when PUBLIC_S3_PROXY is off for a directory-shaped path', function () {
    $this->get('/storage-proxy/models')
        ->assertNotFound();
});

test('storage-proxy returns 404 when PUBLIC_S3_PROXY is off even for a path-traversal attempt', function () {
    // Short-circuit fires before `hasPathTraversalSegments`, so the
    // response is still a 404 and doesn't leak timing information
    // about which guard rejected the request.
    $this->get('/storage-proxy/../etc/passwd')
        ->assertNotFound();
});
