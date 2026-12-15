<?php

namespace Tests\Unit\Rules;

use App\Rules\CssColor;

dataset('validColorProvider', function () {
    return [
        'hex 3-digit' => ['#abc'],
        'hex 6-digit' => ['#3c8dbc'],
        'hex uppercase' => ['#FFFFFF'],
        'hex 4-digit rgba' => ['#abcd'],
        'hex 8-digit rgba' => ['#3c8dbc80'],
        'rgb' => ['rgb(10,20,30)'],
        'rgb with spaces' => ['rgb( 10 , 20 , 30 )'],
        'rgba' => ['rgba(10,20,30,0.5)'],
        'hsl' => ['hsl(120,50%,50%)'],
        'hsla' => ['hsla(120,50%,50%,0.8)'],
    ];
});

test('validate passes for valid colors', function (string $color) {
    $failed = false;
    (new CssColor)->validate('color', $color, function () use (&$failed) {
        $failed = true;
    });

    expect($failed)->toBeFalse("Expected '{$color}' to pass validation but it failed.");
})->with('validColorProvider');

dataset('invalidColorProvider', function () {
    return [
        'named color' => ['red'],
        'css injection payload' => ['red; }body{background:url(//evil.com)} .x{color: #'],
        'expression' => ['expression(alert(1))'],
        'url()' => ['url(http://evil.com)'],
        'value with semicolon' => ['#3c8dbc; color: red'],
        'empty string' => [''],
        'arbitrary string' => ['not-a-color'],
        'javascript scheme' => ['javascript:alert(1)'],
    ];
});

test('validate fails for invalid colors', function (string $color) {
    $failed = false;
    (new CssColor)->validate('color', $color, function () use (&$failed) {
        $failed = true;
    });

    expect($failed)->toBeTrue("Expected '{$color}' to fail validation but it passed.");
})->with('invalidColorProvider');

test('sanitize returns value for valid colors', function (string $color) {
    expect(CssColor::sanitize($color, '#000000'))->toBe($color);
})->with('validColorProvider');

test('sanitize returns default for invalid colors', function (string $color) {
    expect(CssColor::sanitize($color, '#000000'))->toBe('#000000');
})->with('invalidColorProvider');

test('sanitize returns default for null', function () {
    expect(CssColor::sanitize(null, '#fallback'))->toBe('#fallback');
});
