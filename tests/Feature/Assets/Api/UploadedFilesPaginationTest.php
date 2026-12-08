<?php

use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\User;

beforeEach(function () {
    $this->user = User::factory()->superuser()->create();
    $this->asset = Asset::factory()->create();
});

function createUploadLog(string $filename): void
{
    $log = new Actionlog;
    $log->item_id = test()->asset->id;
    $log->item_type = Asset::class;
    $log->action_type = 'uploaded';
    $log->filename = $filename;
    $log->created_by = test()->user->id;
    $log->save();
}

test('page one returns first items', function () {
    foreach (range(1, 10) as $i) {
        createUploadLog(sprintf('PAG-TEST-%03d.jpg', $i));
    }

    $filenames = $this->actingAsForApi($this->user)
        ->getJson(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'page' => 1,
            'limit' => 5,
            'sort' => 'filename',
            'order' => 'asc',
        ]))
        ->assertOk()
        ->json('rows.*.filename');

    expect($filenames)->toEqual(['PAG-TEST-001.jpg', 'PAG-TEST-002.jpg', 'PAG-TEST-003.jpg', 'PAG-TEST-004.jpg', 'PAG-TEST-005.jpg']);
});

test('page two returns second set of items', function () {
    foreach (range(1, 10) as $i) {
        createUploadLog(sprintf('PAG-TEST-%03d.jpg', $i));
    }

    $filenames = $this->actingAsForApi($this->user)
        ->getJson(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'page' => 2,
            'limit' => 5,
            'sort' => 'filename',
            'order' => 'asc',
        ]))
        ->assertOk()
        ->json('rows.*.filename');

    expect($filenames)->toEqual(['PAG-TEST-006.jpg', 'PAG-TEST-007.jpg', 'PAG-TEST-008.jpg', 'PAG-TEST-009.jpg', 'PAG-TEST-010.jpg']);
});

test('offset returns correct items', function () {
    foreach (range(1, 10) as $i) {
        createUploadLog(sprintf('PAG-TEST-%03d.jpg', $i));
    }

    $filenames = $this->actingAsForApi($this->user)
        ->getJson(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'offset' => 5,
            'limit' => 5,
            'sort' => 'filename',
            'order' => 'asc',
        ]))
        ->assertOk()
        ->json('rows.*.filename');

    expect($filenames)->toEqual(['PAG-TEST-006.jpg', 'PAG-TEST-007.jpg', 'PAG-TEST-008.jpg', 'PAG-TEST-009.jpg', 'PAG-TEST-010.jpg']);
});

test('page param respects limit', function () {
    foreach (range(1, 10) as $i) {
        createUploadLog(sprintf('PAG-TEST-%03d.jpg', $i));
    }

    $response = $this->actingAsForApi($this->user)
        ->getJson(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'page' => 1,
            'limit' => 4,
        ]))
        ->assertOk();

    expect($response->json('rows'))->toHaveCount(4);
});

test('search filter reflects filtered total not unfiltered count', function () {
    // Regression: total (and the offset clamp that depends on it)
    // used to be computed from the unfiltered query, so a search
    // that narrowed 10 rows down to 2 still reported total=10.
    foreach (range(1, 10) as $i) {
        createUploadLog(sprintf('PAG-TEST-%03d.jpg', $i));
    }
    createUploadLog('needle-one.jpg');
    createUploadLog('needle-two.jpg');

    $response = $this->actingAsForApi($this->user)
        ->getJson(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'search' => 'needle',
            'sort' => 'filename',
            'order' => 'asc',
        ]))
        ->assertOk();

    expect($response->json('total'))->toEqual(2);
    expect($response->json('rows.*.filename'))->toEqual(['needle-one.jpg', 'needle-two.jpg']);
});

test('page beyond results returns empty rows', function () {
    foreach (range(1, 5) as $i) {
        createUploadLog(sprintf('PAG-TEST-%03d.jpg', $i));
    }

    $response = $this->actingAsForApi($this->user)
        ->getJson(route('api.files.index', [
            'object_type' => 'assets',
            'id' => $this->asset->id,
            'page' => 99,
            'limit' => 5,
        ]))
        ->assertOk();

    expect($response->json('rows'))->toHaveCount(0);
    expect($response->json('total'))->toEqual(5);
});
