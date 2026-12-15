<?php

namespace Tests\Unit\Rules;

use App\Rules\AssetTagPatternRule;
use Illuminate\Support\Facades\Validator;

function validate(?string $value): bool
{
    return Validator::make(
        ['pattern' => $value],
        ['pattern' => ['nullable', new AssetTagPatternRule]],
    )->passes();
}

test('pattern with external id placeholder passes', function () {
    expect(validate('SNIPEYHEAD-{external_id}'))->toBeTrue();
});

test('pattern with serial placeholder passes', function () {
    expect(validate('{serial}'))->toBeTrue();
});

test('pattern with hostname placeholder passes', function () {
    expect(validate('inv-{hostname}-2026'))->toBeTrue();
});

test('pattern with model placeholder passes', function () {
    expect(validate('{model}-{external_id}'))->toBeTrue();
});

test('pattern with source placeholder passes', function () {
    expect(validate('{source}-{external_id}'))->toBeTrue();
});

test('empty pattern passes', function () {
    expect(validate(''))->toBeTrue();
});

test('null pattern passes', function () {
    expect(validate(null))->toBeTrue();
});

test('literal prefix without placeholder fails', function () {
    // The exact case that bit real users: a "prefix + dash"
    // pattern with no placeholder. Every record renders to
    // "SNIPEYHEAD-" and only the first saves.
    expect(validate('SNIPEYHEAD-'))->toBeFalse();
});

test('unrelated curly braces do not count as placeholders', function () {
    // Regression guard: a naive is-there-a-brace check would let
    // "DEMO-{unknown}" through, even though {unknown} isn't in
    // the substitution list and renders literally.
    expect(validate('DEMO-{unknown}'))->toBeFalse();
});

test('pattern with placeholder and trailing characters passes', function () {
    expect(validate('{external_id}-v2'))->toBeTrue();
});
