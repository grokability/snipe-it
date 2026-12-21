<?php

namespace Tests\Feature\StorageProxy;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    // Setting::setupCompleted() wants at least one Setting AND at least
    // one User, otherwise CheckForSetup redirects every request to the
    // setup wizard before the route handler runs.
    Setting::factory()->create();
    User::factory()->create();

    // The proxy is a feature flag. Tests under this directory exercise
    // the live code path and need it enabled.
    config(['filesystems.public_s3_proxy' => true]);

    Storage::fake('public');

    // Seed one legitimate public asset and one of each private-prefix
    // shape so a passing test can only come from the controller's
    // explicit denylist, not from the path happening to be missing.
    Storage::disk('public')->put('avatars/user-42.png', 'public-asset-bytes');
    Storage::disk('public')->put('private_uploads/imports/customers.csv', 'private-csv-bytes');
    Storage::disk('public')->put('backups/manual-backup-2026-12-17-12-00-00.zip', 'backup-bytes');
});

test('public asset under an allowed prefix is served', function () {
    $this->get('/storage-proxy/avatars/user-42.png')
        ->assertOk();
});

test('private_uploads prefix is rejected with 404', function () {
    $this->get('/storage-proxy/private_uploads/imports/customers.csv')
        ->assertNotFound();
});

test('backups prefix is rejected with 404', function () {
    $this->get('/storage-proxy/backups/manual-backup-2026-12-17-12-00-00.zip')
        ->assertNotFound();
});

test('mixed-case private_uploads prefix is rejected with 404', function () {
    Storage::disk('public')->put('Private_Uploads/imports/mixed.csv', 'mixed-case-bytes');

    $this->get('/storage-proxy/Private_Uploads/imports/mixed.csv')
        ->assertNotFound();
});

test('mixed-case backups prefix is rejected with 404', function () {
    Storage::disk('public')->put('BACKUPS/manual-backup-2026-12-17-12-00-00.zip', 'mixed-case-bytes');

    $this->get('/storage-proxy/BACKUPS/manual-backup-2026-12-17-12-00-00.zip')
        ->assertNotFound();
});

test('path with private_uploads in the middle is NOT rejected by the prefix check', function () {
    // The denylist is prefix-only on purpose. A legitimate public asset
    // whose filename happens to contain the substring "private_uploads"
    // should not be collateral damage.
    Storage::disk('public')->put('avatars/private_uploads_profile.png', 'legit-bytes');

    $this->get('/storage-proxy/avatars/private_uploads_profile.png')
        ->assertOk();
});
