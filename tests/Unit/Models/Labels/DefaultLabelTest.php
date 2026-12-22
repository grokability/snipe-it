<?php

namespace Tests\Unit\Models\Labels;

use App\Models\Labels\DefaultLabel;

/**
 * @link https://app.shortcut.com/grokability/story/29281
 */
test('handles zero values for columns gracefully', function () {
    $this->settings->set([
        'labels_width' => 0.00000,
        'labels_display_sgutter' => 0.00000,
    ]);

    // simply ensuring constructor didn't throw exception...
    expect(new DefaultLabel)->toBeInstanceOf(DefaultLabel::class);
});

/**
 * @link https://app.shortcut.com/grokability/story/29281
 */
test('handles zero values for rows gracefully', function () {
    $this->settings->set([
        'labels_height' => 0.00000,
        'labels_display_bgutter' => 0.00000,
    ]);

    // simply ensuring constructor didn't throw exception...
    expect(new DefaultLabel)->toBeInstanceOf(DefaultLabel::class);
});

test('handles column denominator that resolves to zero gracefully', function () {
    $this->settings->set([
        'labels_width' => 0.1,
        'labels_display_sgutter' => -0.1,
    ]);

    $label = new DefaultLabel;

    expect($label->getColumns())->toBe(1);
});

test('handles row denominator that resolves to zero gracefully', function () {
    $this->settings->set([
        'labels_height' => 0.1,
        'labels_display_bgutter' => -0.1,
    ]);

    $label = new DefaultLabel;

    expect($label->getRows())->toBe(1);
});
