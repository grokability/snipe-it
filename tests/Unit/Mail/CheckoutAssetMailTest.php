<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckoutAssetMail;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Location;
use App\Models\User;

dataset('data', function () {
    yield 'Asset requiring acceptance' => [
        function () {
            $asset = Asset::factory()->requiresAcceptance()->create();

            return [
                'asset' => $asset,
                'acceptance' => CheckoutAcceptance::factory()->for($asset, 'checkoutable')->create(),
                'first_time_sending' => true,
                'expected_subject' => trans('mail.Asset_Checkout_Notification', ['tag' => $asset->asset_tag]),
                'expected_opening' => 'A new item has been checked out under your name that requires acceptance, details are below.',
            ];
        },
    ];

    yield 'Asset not requiring acceptance' => [
        function () {
            $asset = Asset::factory()->doesNotRequireAcceptance()->create();

            return [
                'asset' => $asset,
                'acceptance' => null,
                'first_time_sending' => true,
                'expected_subject' => trans('mail.Asset_Checkout_Notification', ['tag' => $asset->asset_tag]),
                'expected_opening' => 'A new item has been checked out under your name, details are below.',
            ];
        },
    ];

    yield 'Reminder' => [
        function () {
            return [
                'asset' => Asset::factory()->requiresAcceptance()->create(),
                'acceptance' => CheckoutAcceptance::factory()->create(),
                'first_time_sending' => false,
                'expected_subject' => 'Reminder: You have Unaccepted Items',
                'expected_opening' => 'An item was recently checked out under your name that requires acceptance, details are below.',
            ];
        },
    ];
});

test('subject line and opening', function ($data) {
    [
        'asset' => $asset,
        'acceptance' => $acceptance,
        'first_time_sending' => $firstTimeSending,
        'expected_subject' => $expectedSubject,
        'expected_opening' => $expectedOpening,
    ] = $data;

    (new CheckoutAssetMail(
        $asset,
        User::factory()->create(),
        User::factory()->create(),
        $acceptance,
        'A note goes here',
        $firstTimeSending,
    ))->assertHasSubject($expectedSubject)
        ->assertSeeInText($expectedOpening);
})->with('data');

dataset('checkoutTargetsWithLocation', function () {
    yield 'User' => [
        function () {
            return [
                'target' => User::factory()
                    ->forLocation(['name' => 'Tatooine'])
                    ->create(),
                'expected_location_name' => 'Tatooine',
            ];
        },
    ];

    yield 'Asset' => [
        function () {
            return [
                'target' => Asset::factory()
                    ->forLocation(['name' => 'Hoth'])
                    ->create(),
                'expected_location_name' => 'Hoth',
            ];
        },
    ];

    yield 'Location' => [
        function () {
            return [
                'target' => Location::factory()->create(['name' => 'Echo Base']),
                'expected_location_name' => 'Echo Base',
            ];
        },
    ];
});

test('shows location of checkout target', function ($data) {
    ['target' => $target, 'expected_location_name' => $expectedLocationName] = $data;

    $r2d2 = Asset::factory()->create();

    $mail = new CheckoutAssetMail($r2d2, $target, User::factory()->create(), null, null);

    $mail->assertSeeInOrderInText([trans('general.location'), $expectedLocationName]);
})->with('checkoutTargetsWithLocation');

test('does not show location when user has no location', function () {
    $han = User::factory()->create(['location_id' => null]);
    $r2d2 = Asset::factory()->create(['rtd_location_id' => null]);

    $mail = new CheckoutAssetMail($r2d2, $han, User::factory()->create(), null, null);

    $mail->assertDontSeeInText(trans('general.location'));
});

test('shows default location when asset has one', function () {
    $r2d2 = Asset::factory()->create([
        'rtd_location_id' => Location::factory()->create(['name' => 'Yavin 4'])->id,
    ]);

    $mail = new CheckoutAssetMail($r2d2, User::factory()->create(), User::factory()->create(), null, null);

    $mail->assertSeeInOrderInText([trans('admin/hardware/form.default_location'), 'Yavin 4']);
});

test('does not show default location when asset has none', function () {
    $r2d2 = Asset::factory()->create(['rtd_location_id' => null]);

    $mail = new CheckoutAssetMail($r2d2, User::factory()->create(), User::factory()->create(), null, null);

    $mail->assertDontSeeInText(trans('admin/hardware/form.default_location'));
});
