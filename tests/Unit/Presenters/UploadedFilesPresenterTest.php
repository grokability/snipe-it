<?php

namespace Tests\Unit\Presenters;

use App\Presenters\UploadedFilesPresenter;

test('layout includes actions column by default', function () {
    $layout = json_decode(UploadedFilesPresenter::dataTableLayout(), true);

    expect(array_column($layout, 'field'))->toContain('available_actions');
});

test('layout omits actions column when hidden', function () {
    $layout = json_decode(
        UploadedFilesPresenter::dataTableLayout(['available_actions']),
        true
    );

    expect(array_column($layout, 'field'))->not->toContain('available_actions');
});
