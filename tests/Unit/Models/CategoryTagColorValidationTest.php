<?php

/**
 * GHSA-8rcp-h6xj-5v7h: write-time validation on tag_color so a CSS
 * declaration-injection payload cannot land in the DB in the first
 * place. The same rule shape ships on Company, Department, Location,
 * Manufacturer, Supplier, and MaintenanceType. Category is the
 * representative here because the advisory PoC targeted it.
 *
 * The rule itself (`'nullable|css_color'`) routes to the shared
 * `App\Rules\CssColor::PATTERN` anchored regex, which accepts hex /
 * rgb / rgba / hsl / hsla color values and rejects everything else
 * (keywords, trailing declarations, bare numbers, etc.).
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

test('hex variants pass', function () {
    foreach (['#fff', '#ffff', '#ffffff', '#ffffffff', '#AABBCC'] as $color) {
        $category = Category::factory()->make(['tag_color' => $color]);
        expect($category->isValid())->toBeTrue("Expected {$color} to pass validation");
    }
});

test('rgb, rgba, hsl, and hsla pass', function () {
    foreach ([
        'rgb(255, 0, 0)',
        'rgba(255, 0, 0, 0.5)',
        'hsl(120, 100%, 50%)',
        'hsla(120, 100%, 50%, 0.3)',
    ] as $color) {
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

test('trailing declaration after a valid rgba is rejected', function () {
    $category = Category::factory()->make([
        'tag_color' => 'rgba(255, 0, 0, 0.3); display:none',
    ]);

    expect($category->isValid())->toBeFalse();
    expect($category->getErrors()->toArray())->toHaveKey('tag_color');
});

test('color keyword is rejected', function () {
    $category = Category::factory()->make(['tag_color' => 'red']);

    expect($category->isValid())->toBeFalse();
});

test('malformed hex is rejected', function () {
    foreach (['#x', '#aabbccdde', 'aabbcc', '#aabbcc;'] as $color) {
        $category = Category::factory()->make(['tag_color' => $color]);
        expect($category->isValid())->toBeFalse("Expected {$color} to fail validation");
    }
});
