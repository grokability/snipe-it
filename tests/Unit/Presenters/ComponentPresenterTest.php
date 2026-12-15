<?php

namespace Tests\Unit\Presenters;

use App\Models\Component;

test('dynamic url', function () {
    $this->settings->set(['locale' => 'en-US']);

    $component = Component::factory()->create([
        'serial' => 'SN-123',
        'model_number' => 'MN-123',
    ]);

    expect($component->present()->dynamicUrl('https://example.com/{LOCALE}/{SERIAL}/{MODEL_NUMBER}'))->toEqual('https://example.com/en-US/SN-123/MN-123');
});
