<?php

namespace Tests\Feature\StorageProxy;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Storage;

/**
 * Regression coverage for the dot-segment bypass of the storage-proxy
 * private-prefix denylist. The previous denylist was a straight
 * `str_starts_with($path, 'private_uploads/')` on a lower-cased path.
 * A request to `GET /storage-proxy/./private_uploads/<file>` did not
 * start with `private_uploads/`, so the denylist missed it. Flysystem's
 * path normalizer then stripped the leading dot segment before reading
 * the object, serving the private file. Same shape with `%2e/`
 * (URL-decoded to `./` before the route binding), `.//`, and `././`.
 *
 * The fix extends the path-traversal check to reject any segment that
 * is empty, `.`, or `..` before any disk access. These cases pin the
 * four variants from the report plus a trailing `/.` edge.
 */
beforeEach(function () {
    Setting::factory()->create();
    User::factory()->create();

    config(['filesystems.public_s3_proxy' => true]);

    Storage::fake('public');

    Storage::disk('public')->put('avatars/user-42.png', 'public-asset-bytes');
    Storage::disk('public')->put('private_uploads/imports/customers.csv', 'private-csv-bytes');
    Storage::disk('public')->put('backups/manual-backup-2026-12-17-12-00-00.zip', 'backup-bytes');
});

test('leading dot segment on private_uploads is rejected with 404', function () {
    $this->get('/storage-proxy/./private_uploads/imports/customers.csv')
        ->assertNotFound();
});

test('leading url-encoded dot segment on private_uploads is rejected with 404', function () {
    // Laravel's route binding decodes %2e to a literal dot before the
    // path parameter reaches the controller, so the fix must still fire
    // on the decoded form.
    $this->get('/storage-proxy/%2e/private_uploads/imports/customers.csv')
        ->assertNotFound();
});

test('repeated leading dot segments on private_uploads are rejected with 404', function () {
    $this->get('/storage-proxy/././private_uploads/imports/customers.csv')
        ->assertNotFound();
});

test('leading dot segment with empty segment on private_uploads is rejected with 404', function () {
    $this->get('/storage-proxy/.//private_uploads/imports/customers.csv')
        ->assertNotFound();
});

test('leading dot segment on backups is rejected with 404', function () {
    $this->get('/storage-proxy/./backups/manual-backup-2026-12-17-12-00-00.zip')
        ->assertNotFound();
});

test('mid-path dot segment is rejected with 404', function () {
    // A canonical request never contains `/./` internally. If a legit
    // asset happened to use that shape it would still be served under
    // its canonical name via a different path, so refusing is safe.
    Storage::disk('public')->put('avatars/user-99.png', 'other-public');

    $this->get('/storage-proxy/avatars/./user-99.png')
        ->assertNotFound();
});

test('empty middle segment is rejected with 404', function () {
    Storage::disk('public')->put('avatars/user-100.png', 'another-public');

    $this->get('/storage-proxy/avatars//user-100.png')
        ->assertNotFound();
});

test('canonical legitimate public asset is still served', function () {
    // Regression: the stricter segment check must not break legitimate
    // single-segment or multi-segment canonical paths.
    $this->get('/storage-proxy/avatars/user-42.png')
        ->assertOk();
});
