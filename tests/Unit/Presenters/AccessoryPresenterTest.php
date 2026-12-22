<?php

namespace Tests\Unit\Presenters;

use App\Models\Accessory;

test('dynamic url', function () {
    $this->settings->set(['locale' => 'en-US']);

    $accessory = Accessory::factory()->create(['model_number' => 'MN-123']);

    expect($accessory->present()->dynamicUrl('https://example.com/{LOCALE}/{MODEL_NUMBER}'))->toEqual('https://example.com/en-US/MN-123');
});
