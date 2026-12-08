<?php

use App\Models\Labels\CustomUserLabel;
use App\Models\User;

function sheetPayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'My Sheet Label',
        'template' => 'DefaultLabel',
        'type' => 'sheet',
        'content' => contentPayload(),
        'supports' => [
            'asset_tag' => false,
            'barcode_1d' => true,
            'barcode_2d' => true,
            'fields' => 4,
            'logo' => true,
            'title' => true,
        ],
        'page' => [
            'width' => 215.9,
            'height' => 279.4,
            'margin_top' => 12.7,
            'margin_right' => 5.58,
            'margin_bottom' => 12.7,
            'margin_left' => 5.58,
        ],
        'grid' => [
            'columns' => 3,
            'rows' => 9,
            'column_spacing' => 1.27,
            'row_spacing' => 1.778,
        ],
        'label' => [
            'width' => 66.675,
            'height' => 25.4,
            'border' => 0,
            'padding_top' => 0,
            'padding_right' => 0,
            'padding_bottom' => 0,
            'padding_left' => 0,
        ],
    ], $overrides);
}

function contentPayload(array $overrides = []): array
{
    return array_replace([
        'tag_font' => 'freemono',
        'title_font' => 'freesans',
        'field_label_font' => 'freesans',
        'field_value_font' => 'freemono',

        'barcode_size' => 6,
        'barcode_margin' => 1,
        'barcode_2d_size' => 6,
        'barcode2D_h_align' => 'C',
        'barcode2D_v_align' => 'C',

        'tag_alignment' => 'L',
        'tag_font_size' => 10,
        'tag_offset_x' => 0,
        'tag_offset_y' => 0,

        'title_font_size' => 10,
        'title_margin' => 0,
        'title_offset_x' => 0,

        'field_label_font_size' => 8,
        'field_label_margin' => 0,
        'field_value_font_size' => 8,
        'field_value_margin' => 0,
    ], $overrides);
}

function tapePayload(array $overrides = []): array
{
    return array_replace_recursive([
        'name' => 'My Tape Label',
        'template' => 'StandardTape',
        'type' => 'tape',
        'content' => contentPayload(),
        'supports' => [
            'asset_tag' => true,
            'barcode_1d' => true,
            'barcode_2d' => true,
            'fields' => 5,
            'logo' => true,
            'title' => true,
        ],
        'dimensions' => [
            'width' => 50,
            'height' => 24,
            'label_gap' => 3,
        ],
    ], $overrides);
}

function makeCustomTapeLabel(array $attributes = []): CustomUserLabel
{
    return CustomUserLabel::create(array_replace([
        'name' => 'Existing Tape Label',
        'base_label' => 'StandardTape',
        'type' => 'tape',
        'overrides' => [],
        'config_snapshot' => [
            'unit' => 'mm',
            'template' => 'StandardTape',
            'type' => 'tape',
            'name' => 'Existing Tape Label',
            'dimensions' => ['width' => 50.0, 'height' => 24.0, 'label_gap' => 3.0],
            'content' => tapePayload()['content'],
            'supports' => tapePayload()['supports'],
        ],
        'is_default' => false,
    ], $attributes));
}

test('store creates sheet label with submitted grid', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.labels.store'), sheetPayload([
            'grid' => ['rows' => 7, 'columns' => 2],
        ]))
        ->assertRedirect(route('settings.labels.index'))
        ->assertSessionHas('success');

    $label = CustomUserLabel::where('name', 'My Sheet Label')->firstOrFail();

    expect($label->type)->toBe('sheet');
    expect($label->base_label)->toBe('DefaultLabel');
    expect($label->config_snapshot['grid']['rows'])->toEqual(7);
    expect($label->config_snapshot['grid']['columns'])->toEqual(2);
});

test('store creates tape label with submitted dimensions', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.labels.store'), tapePayload([
            'dimensions' => ['width' => 62, 'height' => 29, 'label_gap' => 2],
        ]))
        ->assertRedirect(route('settings.labels.index'))
        ->assertSessionHas('success');

    $label = CustomUserLabel::where('name', 'My Tape Label')->firstOrFail();

    expect($label->type)->toBe('tape');
    expect($label->config_snapshot)->toHaveKey('dimensions');
    expect($label->config_snapshot['dimensions']['width'])->toEqual(62);
    expect($label->config_snapshot['dimensions']['height'])->toEqual(29);
    expect($label->config_snapshot['dimensions']['label_gap'])->toEqual(2);
});

test('store rejects zero rows and columns for sheet', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.labels.store'), sheetPayload([
            'grid' => ['rows' => 0, 'columns' => 0],
        ]))
        ->assertSessionHasErrors(['grid.rows', 'grid.columns']);

    $this->assertDatabaseCount('custom_user_labels', 0);
});

test('store rejects non positive tape dimensions', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.labels.store'), tapePayload([
            'dimensions' => ['width' => 0, 'height' => -5],
        ]))
        ->assertSessionHasErrors(['dimensions.width', 'dimensions.height']);

    $this->assertDatabaseCount('custom_user_labels', 0);
});

test('update persists new sheet grid', function () {
    $label = CustomUserLabel::create([
        'name' => 'Existing Sheet Label',
        'base_label' => 'DefaultLabel',
        'type' => 'sheet',
        'overrides' => [],
        'config_snapshot' => sheetPayload(),
        'is_default' => false,
    ]);

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('settings.labels.update', $label), sheetPayload([
            'name' => 'Existing Sheet Label',
            'grid' => ['rows' => 5, 'columns' => 4],
        ]))
        ->assertRedirect(route('settings.labels.index'))
        ->assertSessionHas('success');

    $label->refresh();

    expect($label->config_snapshot['grid']['rows'])->toEqual(5);
    expect($label->config_snapshot['grid']['columns'])->toEqual(4);
});

test('update persists new tape dimensions', function () {
    $label = makeCustomTapeLabel();

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('settings.labels.update', $label), tapePayload([
            'name' => 'Existing Tape Label',
            'dimensions' => ['width' => 80, 'height' => 30, 'label_gap' => 5],
        ]))
        ->assertRedirect(route('settings.labels.index'))
        ->assertSessionHas('success');

    $label->refresh();

    expect($label->config_snapshot)->toHaveKey('dimensions');
    expect($label->config_snapshot['dimensions']['width'])->toEqual(80);
    expect($label->config_snapshot['dimensions']['height'])->toEqual(30);
    expect($label->config_snapshot['dimensions']['label_gap'])->toEqual(5);
});

test('update rejects non positive tape dimensions', function () {
    $label = makeCustomTapeLabel();

    $this->actingAs(User::factory()->superuser()->create())
        ->put(route('settings.labels.update', $label), tapePayload([
            'dimensions' => ['width' => 0, 'height' => 0],
        ]))
        ->assertSessionHasErrors(['dimensions.width', 'dimensions.height']);
});

// ---------------------------------------------------------------
// destroy() guard
// ---------------------------------------------------------------

test('destroy deletes non default label', function () {
    $label = makeCustomTapeLabel(['is_default' => false]);

    $this->actingAs(User::factory()->superuser()->create())
        ->delete(route('settings.labels.destroy', $label))
        ->assertRedirect(route('settings.labels.index'))
        ->assertSessionHas('success');

    $this->assertSoftDeleted($label);
});

test('destroy blocks deleting the default label', function () {
    $label = makeCustomTapeLabel(['is_default' => true]);

    $this->actingAs(User::factory()->superuser()->create())
        ->delete(route('settings.labels.destroy', $label))
        ->assertRedirect(route('settings.labels.index'))
        ->assertSessionHas('warning');

    $this->assertNotSoftDeleted($label);
});
