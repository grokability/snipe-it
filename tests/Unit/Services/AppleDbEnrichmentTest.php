<?php

namespace Tests\Unit\Services;

use App\Services\AppleDb\AppleDbEnrichment;
use Illuminate\Support\Facades\Http;

function fakeAppleDb(mixed $released, mixed $discontinued): void
{
    Http::fake([
        'api.appledb.dev/device/*' => Http::response([
            'name' => 'Test device',
            'released' => $released,
            'discontinued' => $discontinued,
            'model' => ['A0000'],
        ]),
    ]);
}

beforeEach(function () {
    AppleDbEnrichment::clearCache();
});

test('single release and discontinued dates are parsed', function () {
    fakeAppleDb(released: '2022-06-24', discontinued: '2023-10-30');

    $record = AppleDbEnrichment::canonicalIdentity('Mac14,7');
    expect($record)->not->toBeNull();

    expect($record->releaseDate?->toDateString())->toBe('2022-06-24');
    expect($record->discontinuedDate?->toDateString())->toBe('2023-10-30');
});

test('release date list uses the earliest date', function () {
    // appledb.dev's entry for iPhone14,7 (iPhone 14): the yellow model shipped later
    fakeAppleDb(released: ['2023-03-14', '2022-09-16'], discontinued: '2025-02-19');

    $record = AppleDbEnrichment::canonicalIdentity('iPhone14,7');
    expect($record)->not->toBeNull();

    expect($record->releaseDate?->toDateString())->toBe('2022-09-16');
    expect($record->discontinuedDate?->toDateString())->toBe('2025-02-19');
});

test('discontinued date list uses the latest date', function () {
    fakeAppleDb(released: '2022-09-16', discontinued: ['2024-09-09', 'not a date', '2025-02-19']);

    $record = AppleDbEnrichment::canonicalIdentity('iPhone14,7');
    expect($record)->not->toBeNull();

    expect($record->discontinuedDate?->toDateString())->toBe('2025-02-19');
});

test('list without usable dates gives no date', function () {
    fakeAppleDb(released: [], discontinued: [null, '']);

    $record = AppleDbEnrichment::canonicalIdentity('iPhone14,7');
    expect($record)->not->toBeNull();

    expect($record->releaseDate)->toBeNull();
    expect($record->discontinuedDate)->toBeNull();
});
