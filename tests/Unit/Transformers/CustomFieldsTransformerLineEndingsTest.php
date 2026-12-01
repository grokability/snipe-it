<?php

use App\Http\Transformers\CustomFieldsTransformer;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;

/**
 * Regression for #19965. The /fields API's field_values_array split on
 * CRLF only, so options saved by a browser that sends LF or CR line
 * endings (macOS, Linux, some Chrome configurations) came back as a
 * single bunched-together string with literal newline characters.
 * Mirrors #19429's fix for the Livewire default-values wizard, which
 * handled the same bug class in a different code path.
 */

/** @return array<string, array{string}> */
dataset('lineEndingProvider', function () {
    return [
        'LF' => ["Red\nGreen\nBlue"],
        'CRLF' => ["Red\r\nGreen\r\nBlue"],
        'CR' => ["Red\rGreen\rBlue"],
    ];
});

test('transform custom field splits values regardless of line endings', function (string $fieldValues) {
    $field = CustomField::factory()->create([
        'element' => 'listbox',
        'field_values' => $fieldValues,
    ]);

    $result = (new CustomFieldsTransformer)->transformCustomField($field);

    expect($result['field_values_array'])->toBe(['Red', 'Green', 'Blue']);
})->with('lineEndingProvider');

test('transform custom field with default value splits values regardless of line endings', function (string $fieldValues) {
    $field = CustomField::factory()->create([
        'element' => 'listbox',
        'field_values' => $fieldValues,
    ]);

    $fieldset = CustomFieldset::factory()->create();
    $fieldset->fields()->attach($field, ['order' => 1, 'required' => false]);
    $model = AssetModel::factory()->create(['fieldset_id' => $fieldset->id]);

    $result = (new CustomFieldsTransformer)->transformCustomField($field, $model);

    expect($result['field_values_array'])->toBe(['Red', 'Green', 'Blue']);
})->with('lineEndingProvider');

test('transform custom field returns null values array when field values is empty', function () {
    $field = CustomField::factory()->create([
        'element' => 'text',
        'field_values' => null,
    ]);

    $result = (new CustomFieldsTransformer)->transformCustomField($field);

    expect($result['field_values_array'])->toBeNull();
});

test('field metadata is preserved when an owner adds a default value', function () {
    $field = CustomField::factory()->create(['name' => 'Support <email>', 'field_values' => null]);
    $owner = AssetModel::factory()->hasMultipleCustomFields([$field])->create();
    $owner->defaultValues()->attach($field, ['default_value' => 'reply@example.org']);
    $transformer = new CustomFieldsTransformer;

    $withoutDefault = $transformer->transformCustomField($field);
    $withDefault = $transformer->transformCustomField($field, $owner);

    expect($withoutDefault['name'])->toBe('Support &lt;email&gt;');
    $this->assertArrayNotHasKey('default_value', $withoutDefault);
    expect($withDefault)->toBe($withoutDefault + ['default_value' => 'reply@example.org']);
});

test('lists with and without defaults return sequential rows for keyed collections', function () {
    $this->app->instance('api_current_page', 1);
    $this->app->instance('api_limit_value', 50);
    $fields = CustomField::factory()->count(2)->create()->keyBy('id');
    $owner = AssetModel::factory()->hasMultipleCustomFields($fields->all())->create();
    $transformer = new CustomFieldsTransformer;

    $withoutDefaults = $transformer->transformCustomFields($fields, 2);
    $withDefaults = $transformer->transformCustomFields($fields, 2, $owner);

    expect(array_keys($withoutDefaults['rows']))->toBe([0, 1]);
    expect(array_keys($withDefaults['rows']))->toBe([0, 1]);
    $this->assertArrayNotHasKey('default_value', $withoutDefaults['rows'][0]);
    expect($withDefaults['rows'][0])->toHaveKey('available_actions');
    expect($withDefaults['rows'][0])->toHaveKey('default_value');
    expect($withDefaults['rows'][0]['default_value'])->toBeNull();
});
