<?php

namespace Tests\Unit\Presenters;

use App\Models\Consumable;

test('dynamic url', function () {
    $this->settings->set(['locale' => 'en-US']);

    $consumable = Consumable::factory()->create(['model_number' => 'MN-123']);

    expect($consumable->present()->dynamicUrl('https://example.com/{LOCALE}/{MODEL_NUMBER}'))->toEqual('https://example.com/en-US/MN-123');
});
