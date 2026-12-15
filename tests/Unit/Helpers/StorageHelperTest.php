<?php

namespace Tests\Unit\Helpers;

use App\Helpers\StorageHelper;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Storage;

test('readable path returns null when file missing', function () {
    Storage::fake('public');

    expect(StorageHelper::readablePath('does-not-exist.png'))->toBeNull();
});

test('readable path returns direct disk path on local driver', function () {
    $disk = Storage::fake('public');
    $disk->put('logos/site-logo.png', 'PNGDATA');

    $result = StorageHelper::readablePath('logos/site-logo.png');

    expect($result)->toBe($disk->path('logos/site-logo.png'));
    expect($result)->toBeFile();
    expect(file_get_contents($result))->toBe('PNGDATA');
});

test('readable path materializes to temp file on non local driver', function () {
    // Storage::fake registers a local-backed disk. Overriding the driver
    // config to 's3' exercises the non-local branch while the underlying
    // Flysystem adapter still functions normally for reads.
    $disk = Storage::fake('public');
    Config::set('filesystems.disks.public.driver', 's3');
    $disk->put('companies/acme.jpg', 'JPEGBYTES');

    $result = StorageHelper::readablePath('companies/acme.jpg');

    expect($result)->toBeString();
    expect($result)->not->toBe($disk->path('companies/acme.jpg'));
    expect($result)->toEndWith('.jpg');
    expect($result)->toBeFile();
    expect(file_get_contents($result))->toBe('JPEGBYTES');

    @unlink($result);
});

test('readable path preserves missing extension on non local driver', function () {
    // getimagesize() sniffs by content, not extension, when the extension
    // is absent, so we should still return a usable temp file.
    $disk = Storage::fake('public');
    Config::set('filesystems.disks.public.driver', 's3');
    $disk->put('blobs/nofext', 'RAW');

    $result = StorageHelper::readablePath('blobs/nofext');

    expect($result)->toBeString();
    expect($result)->toBeFile();
    expect(file_get_contents($result))->toBe('RAW');
    expect(basename($result))->not->toMatch('/\.[a-z0-9]+$/i');

    @unlink($result);
});
