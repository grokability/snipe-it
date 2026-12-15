<?php

/**
 * GHSA-8rcp-h6xj-5v7h: write-time hex-only validation on tag_color
 * so a CSS-injection payload cannot land in the DB in the first
 * place. The same rule shape ships on Company, Department, Location,
 * Manufacturer, Supplier and MaintenanceType. Category is the
 * representative here because the advisory PoC targeted it.
 */

namespace Tests\Unit\Models;

use App\Models\Category;

pest()->group('security');

test('valid hex tag color passes validation', function () {
    $category = Category::factory()->make([
        'tag_color' => '#aabbcc',
    ]);

    expect($category->isValid())->toBeTrue();
});

test('six digit hex variants pass', function () {
    foreach (['#fff', '#ffff', '#ffffff', '#ffffffff', '#AABBCC'] as $color) {
        $category = Category::factory()->make(['tag_color' => $color]);
        expect($category->isValid())->toBeTrue("Expected {$color} to pass validation");
    }
});

test('null tag color passes validation', function () {
    $category = Category::factory()->make(['tag_color' => null]);

    expect($category->isValid())->toBeTrue();
});

test('css injection payload is rejected', function () {
    $category = Category::factory()->make([
        'tag_color' => 'red; position:fixed; top:0; left:0; background:url(http://evil.example/)',
    ]);

    expect($category->isValid())->toBeFalse();
    expect($category->getErrors()->toArray())->toHaveKey('tag_color');
});

test('color keyword is rejected', function () {
    $category = Category::factory()->make(['tag_color' => 'red']);

    expect($category->isValid())->toBeFalse();
});

test('rgb function is rejected', function () {
    $category = Category::factory()->make(['tag_color' => 'rgb(255, 0, 0)']);

    expect($category->isValid())->toBeFalse();
});

test('malformed hex is rejected', function () {
    foreach (['#x', '#aabbccdde', 'aabbcc', '#aabbcc;'] as $color) {
        $category = Category::factory()->make(['tag_color' => $color]);
        expect($category->isValid())->toBeFalse("Expected {$color} to fail validation");
    }
});
