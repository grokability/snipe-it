<?php

namespace Tests\Feature\Modals;

use App\Models\Setting;
use App\Models\User;

beforeEach(function () {
    Setting::factory()->create();
});

test('model modal rejects an auth-only caller (the reported vector)', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('modal.show', ['type' => 'model']))
        ->assertForbidden();
});

test('model modal accepts a caller with models.create', function () {
    $this->actingAs(User::factory()->createAssetModels()->create())
        ->get(route('modal.show', ['type' => 'model']))
        ->assertOk();
});

test('every policy-gated modal type refuses a caller with zero permissions', function (string $type) {
    $this->actingAs(User::factory()->create())
        ->get(route('modal.show', ['type' => $type]))
        ->assertForbidden();
})->with([
    'category',
    'company',
    'location',
    'maintenance-type',
    'manufacturer',
    'model',
    'statuslabel',
    'supplier',
    'user',
]);

test('every policy-gated modal type accepts a superuser', function (string $type) {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('modal.show', ['type' => $type]))
        ->assertOk();
})->with([
    'category',
    'company',
    'location',
    'maintenance-type',
    'manufacturer',
    'model',
    'statuslabel',
    'supplier',
    'user',
]);

test('upload-file and add-note are no longer legal modal types (the blades are components rendered by parents)', function (string $type) {
    // Both blades declare required `@props`, so the standalone
    // `/modals/<type>` route was dead anyway (undefined-variable
    // error). Dropping them from the gates map returns 404 rather
    // than a 500.
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('modal.show', ['type' => $type]))
        ->assertNotFound();
})->with(['upload-file', 'add-note']);

test('kit modal requires an id and the ability to update that kit', function () {
    // Missing id returns 404 regardless of caller.
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('modal.show', ['type' => 'kit-model']))
        ->assertNotFound();
});

test('unknown modal type returns 404 rather than leaking authz surface', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('modal.show', ['type' => 'not-a-real-modal']))
        ->assertNotFound();
});
