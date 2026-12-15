<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckinAssetMail;
use App\Models\Asset;
use App\Models\Location;
use App\Models\User;

test('shows location asset landed at instead of users location', function () {
    $luke = User::factory()
        ->forLocation(['name' => 'Tatooine'])
        ->create();

    $r2d2 = Asset::factory()
        ->forLocation(['name' => 'Dagobah'])
        ->create();

    $mail = new CheckinAssetMail($r2d2, $luke, User::factory()->create(), null);

    $mail->assertSeeInOrderInText([trans('general.location'), 'Dagobah']);
    $mail->assertDontSeeInText('Tatooine');
});

test('does not show location when asset has no location', function () {
    $luke = User::factory()
        ->forLocation(['name' => 'Tatooine'])
        ->create();
    $r2d2 = Asset::factory()->create(['location_id' => null, 'rtd_location_id' => null]);

    $mail = new CheckinAssetMail($r2d2, $luke, User::factory()->create(), null);

    $mail->assertDontSeeInText(trans('general.location'));
});

test('shows default location when asset has one', function () {
    $r2d2 = Asset::factory()->create([
        'rtd_location_id' => Location::factory()->create(['name' => 'Yavin 4'])->id,
    ]);

    $mail = new CheckinAssetMail($r2d2, User::factory()->create(), User::factory()->create(), null);

    $mail->assertSeeInOrderInText([trans('admin/hardware/form.default_location'), 'Yavin 4']);
});

test('does not show default location when asset has none', function () {
    $r2d2 = Asset::factory()->create(['rtd_location_id' => null]);

    $mail = new CheckinAssetMail($r2d2, User::factory()->create(), User::factory()->create(), null);

    $mail->assertDontSeeInText(trans('admin/hardware/form.default_location'));
});
