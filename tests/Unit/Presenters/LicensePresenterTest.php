<?php

namespace Tests\Unit\Presenters;

use App\Models\License;

test('dynamic url', function () {
    $this->settings->set(['locale' => 'en-US']);

    $license = License::factory()->create();

    expect($license->present()->dynamicUrl('https://example.com/{LOCALE}'))->toEqual('https://example.com/en-US');
});
