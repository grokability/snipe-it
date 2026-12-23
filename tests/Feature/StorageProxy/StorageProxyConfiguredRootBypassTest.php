<?php

namespace Tests\Feature\StorageProxy;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * When the public disk is configured with a
 * non-empty root (shared-bucket S3 proxy with
 * `PUBLIC_AWS_BUCKET_ROOT=acme-root`), the earlier private-prefix
 * denylist ran on the unnormalized path, so a request like
 * `/storage-proxy/acme-root/private_uploads/secret.csv` slipped past
 * the check (it does not literally start with `private_uploads/`),
 * had the root stripped by the controller, and resolved to the
 * private key under the shared bucket.
 *
 * A second shape (public root empty, default disk root
 * `PRIVATE_AWS_BUCKET_ROOT=acme-root`, same bucket) bypassed through
 * the same gap: no public-root strip happens, the denylist does not
 * know about the private-disk root, and the public disk reads the
 * private key directly.
 *
 * Fix: strip the public disk root before the denylist runs, and
 * extend the denylist to reject paths that target the default disk's
 * configured root + `private_uploads/` or `backups/`.
 */
beforeEach(function () {
    Setting::factory()->create();
    User::factory()->create();

    config(['filesystems.public_s3_proxy' => true]);

    Storage::fake('public');
});

test('shared-root bypass: public-disk root fronting private_uploads is rejected', function () {
    // Simulate `PUBLIC_AWS_BUCKET_ROOT=acme-root`. The fake public
    // disk doesn't actually consult the config's `root` key, but the
    // controller's root-strip + hasPrivatePrefix path does.
    config(['filesystems.disks.public.root' => 'acme-root']);

    // Seed a plausible private file under the stripped path so the
    // controller would reach fileExists() if the denylist missed.
    Storage::disk('public')->put('private_uploads/payroll/salaries.csv', 'top-secret-bytes');

    $this->get('/storage-proxy/acme-root/private_uploads/payroll/salaries.csv')
        ->assertNotFound();
});

test('shared-root bypass: public-disk root fronting backups is rejected', function () {
    config(['filesystems.disks.public.root' => 'acme-root']);

    Storage::disk('public')->put('backups/db-backup.zip', 'backup-bytes');

    $this->get('/storage-proxy/acme-root/backups/db-backup.zip')
        ->assertNotFound();
});

test('cross-root bypass: default-disk root fronting private_uploads is rejected when public root is empty', function () {
    // The public disk has no root prefix. The default (private) disk
    // sits under `acme-root/`. A request shaped as
    // `/storage-proxy/acme-root/private_uploads/<key>` hits the same
    // bucket key the private disk would reach.
    config(['filesystems.disks.public.root' => '']);
    config(['filesystems.default' => 's3_private']);
    config(['filesystems.disks.s3_private.root' => 'acme-root']);

    Storage::disk('public')->put('acme-root/private_uploads/payroll/salaries.csv', 'top-secret-bytes');

    $this->get('/storage-proxy/acme-root/private_uploads/payroll/salaries.csv')
        ->assertNotFound();
});

test('cross-root bypass: default-disk root fronting backups is rejected when public root is empty', function () {
    config(['filesystems.disks.public.root' => '']);
    config(['filesystems.default' => 's3_private']);
    config(['filesystems.disks.s3_private.root' => 'acme-root']);

    Storage::disk('public')->put('acme-root/backups/db-backup.zip', 'backup-bytes');

    $this->get('/storage-proxy/acme-root/backups/db-backup.zip')
        ->assertNotFound();
});

test('legitimate public asset under a configured public root is still served', function () {
    // Positive regression: the root-strip path has to still serve
    // real public assets when the admin has configured a root prefix.
    config(['filesystems.disks.public.root' => 'acme-root']);

    Storage::disk('public')->put('avatars/user-42.png', 'public-bytes');

    $this->get('/storage-proxy/acme-root/avatars/user-42.png')
        ->assertOk();
});

test('legitimate public asset without a configured public root is still served', function () {
    // Positive regression: default (empty-root) deployments unaffected.
    config(['filesystems.disks.public.root' => '']);

    Storage::disk('public')->put('avatars/user-42.png', 'public-bytes');

    $this->get('/storage-proxy/avatars/user-42.png')
        ->assertOk();
});
