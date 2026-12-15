<?php

namespace Tests\Unit\Presenters;

use App\Models\Asset;
use App\Models\AssetModel;

test('dynamic url', function () {
    $this->settings->set(['locale' => 'en-US']);

    $assetModel = AssetModel::factory()->create([
        'model_number' => 'MN-123',
        'name' => 'Macbook',
    ]);

    $asset = Asset::factory()
        ->for($assetModel, 'model')
        ->create(['serial' => 'SN-123']);

    expect($asset->present()->dynamicUrl('https://example.com/{LOCALE}/{SERIAL}/{MODEL_NUMBER}/{MODEL_NAME}'))->toEqual('https://example.com/en-US/SN-123/MN-123/Macbook');
});
