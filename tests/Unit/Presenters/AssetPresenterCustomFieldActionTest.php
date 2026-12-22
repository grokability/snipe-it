<?php

use App\Models\Asset;
use App\Models\AssetModel;

it('resolves a custom field action URL', function () {
    $asset = new Asset();

    $model = new AssetModel();
    $model->name = 'MacBook Pro';
    $model->model_number = 'A2780';

    $asset->setRelation('model', $model);

    $url = $asset->present()->customFieldActionUrl(
        'anydesk:{VALUE}',
        '1185447308'
    );

    expect($url)->toBe('anydesk:1185447308');
});

it('returns null for an empty custom field value', function () {
    $asset = new Asset();

    expect(
        $asset->present()->customFieldActionUrl(
            'anydesk:{VALUE}',
            ''
        )
    )->toBeNull();
});

it('returns null for an empty URL template', function () {
    $asset = new Asset();

    expect(
        $asset->present()->customFieldActionUrl(
            '',
            '1185447308'
        )
    )->toBeNull();
});

it('URL encodes custom field values', function () {
    $asset = new Asset();

    $model = new AssetModel();
    $model->name = 'MacBook Pro';
    $model->model_number = 'A2780';

    $asset->setRelation('model', $model);

    $url = $asset->present()->customFieldActionUrl(
        'https://example.com/connect/{VALUE}',
        'device 123'
    );

    expect($url)->toBe(
        'https://example.com/connect/device%20123'
    );
});

it('resolves multiple URL placeholders', function () {
    $asset = new Asset();
    $asset->serial = 'ABC123';

    $model = new AssetModel();
    $model->name = 'MacBook Pro';
    $model->model_number = 'A2780';

    $asset->setRelation('model', $model);

    $url = $asset->present()->customFieldActionUrl(
        'https://example.com/{SERIAL}/{MODEL_NAME}/{MODEL_NUMBER}/{VALUE}',
        '1185447308'
    );

    expect($url)->toBe(
        'https://example.com/ABC123/MacBook+Pro/A2780/1185447308'
    );
});

it('resolves the locale placeholder', function () {
    $asset = new Asset();

    $model = new AssetModel();
    $model->name = 'MacBook Pro';
    $model->model_number = 'A2780';

    $asset->setRelation('model', $model);

    $url = $asset->present()->customFieldActionUrl(
        'https://example.com/{LOCALE}/{VALUE}',
        '1185447308'
    );

    $locale = \App\Models\Setting::getSettings()->locale;

    expect($url)->toBe(
        "https://example.com/{$locale}/1185447308"
    );
});