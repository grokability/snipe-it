<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckoutAssetMail;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

test('subject line and opening', function (Asset $asset, ?CheckoutAcceptance $acceptance, bool $firstTimeSending, string $expectedSubject, string $expectedOpening) {
    (new CheckoutAssetMail(
        $asset,
        User::factory()->create(),
        User::factory()->create(),
        $acceptance,
        'A note goes here',
        $firstTimeSending,
    ))->assertHasSubject($expectedSubject)
        ->assertSeeInText($expectedOpening);
})->with([
    'Asset requiring acceptance' => [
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
    ],

    'Asset not requiring acceptance' => [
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
    ],

    'Reminder' => [
        function () {
            return [
                'asset' => Asset::factory()->requiresAcceptance()->create(),
                'acceptance' => CheckoutAcceptance::factory()->create(),
                'first_time_sending' => false,
                'expected_subject' => 'Reminder: You have Unaccepted Items',
                'expected_opening' => 'An item was recently checked out under your name that requires acceptance, details are below.',
            ];
        },
    ],
]);

test('shows location of checkout target', function (Model $target, string $expectedLocationName) {
    $r2d2 = Asset::factory()->create();

    $mail = new CheckoutAssetMail($r2d2, $target, User::factory()->create(), null, null);

    $mail->assertSeeInOrderInText([trans('general.location'), $expectedLocationName]);
})->with([
    'User' => [
        fn () => [
            'target' => User::factory()
                ->forLocation(['name' => 'Tatooine'])
                ->create(),
            'expected_location_name' => 'Tatooine',
        ],
    ],

    'Asset' => [
        fn () => [
            'target' => Asset::factory()
                ->forLocation(['name' => 'Hoth'])
                ->create(),
            'expected_location_name' => 'Hoth',
        ],
    ],

    'Location' => [
        fn () => [
            'target' => Location::factory()->create(['name' => 'Echo Base']),
            'expected_location_name' => 'Echo Base',
        ],
    ],
]);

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
