<?php

/**
 * GHSA-65hf-5j7r-2xvv: ensure the sink-side URL filter in
 * CustomFieldValuesTransformer neutralizes javascript: / data: /
 * vbscript: schemes stored while a URL-format custom field held an
 * earlier format (e.g. ANY) or arrived through a different write
 * path (importer, bulk edit, direct DB).
 */

namespace Tests\Unit\Transformers;

use App\Http\Transformers\CustomFieldValuesTransformer;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;

pest()->group('security');

function assetWithUrlField(string $storedValue): \App\Models\Asset
{
    $fieldset = CustomFieldset::factory()->create(['name' => 'xss-test-fieldset']);
    $field = CustomField::factory()->create([
        'name' => 'Notes URL',
        'format' => 'URL',
        'element' => 'text',
        'display_in_user_view' => 1,
    ]);
    $fieldset->fields()->attach($field->id, [
        'required' => 0,
        'order' => 1,
    ]);

    $model = AssetModel::factory()->create(['fieldset_id' => $fieldset->id]);
    $asset = \App\Models\Asset::factory()->create(['model_id' => $model->id]);
    $asset->setAttribute($field->db_column, $storedValue);
    $asset->save();

    return $asset->fresh();
}

test('javascript scheme is stripped on output', function () {
    $asset = assetWithUrlField('javascript:alert(document.domain)');

    $out = (new CustomFieldValuesTransformer)->transform($asset);
    expect($out['Notes URL']['value'])->toBe('');
});

test('data scheme is stripped on output', function () {
    $asset = assetWithUrlField('data:text/html,<script>alert(1)</script>');

    $out = (new CustomFieldValuesTransformer)->transform($asset);
    expect($out['Notes URL']['value'])->toBe('');
});

test('http url passes through', function () {
    $asset = assetWithUrlField('https://docs.example.com/x');

    $out = (new CustomFieldValuesTransformer)->transform($asset);
    expect($out['Notes URL']['value'])->toBe('https://docs.example.com/x');
});

test('custom app scheme passes through', function () {
    // The whole point of using a deny-list: niche enterprise
    // protocols keep working.
    $asset = assetWithUrlField('vnc://corp.example.com');

    $out = (new CustomFieldValuesTransformer)->transform($asset);
    expect($out['Notes URL']['value'])->toBe('vnc://corp.example.com');
});

test('tabbed javascript scheme is stripped', function () {
    // Browser normalizes control chars out of the scheme
    // before parsing, so the helper must too.
    $asset = assetWithUrlField("java\tscript:alert(1)");

    $out = (new CustomFieldValuesTransformer)->transform($asset);
    expect($out['Notes URL']['value'])->toBe('');
});
