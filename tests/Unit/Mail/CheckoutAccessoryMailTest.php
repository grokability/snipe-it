<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckoutAccessoryMail;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Location;
use App\Models\User;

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
            $leia = User::factory()->create();

            return [
                'target' => Location::factory()->create(['name' => 'Echo Base', 'manager_id' => $leia->id]),
                'expected_location_name' => 'Echo Base',
            ];
        },
    ];
});

test('shows location of checkout target', function ($data) {
    ['target' => $target, 'expected_location_name' => $expectedLocationName] = $data;

    $lightsaber = Accessory::factory()
        ->forLocation(['name' => 'Jedi Temple'])
        ->create();

    $mail = new CheckoutAccessoryMail($lightsaber, $target, User::factory()->create(), null, null);

    $mail->assertSeeInOrderInText([trans('general.location'), $expectedLocationName]);
    $mail->assertDontSeeInText('Jedi Temple');
})->with('checkoutTargetsWithLocation');

test('does not show location when user has no location', function () {
    $han = User::factory()->create(['location_id' => null]);
    $lightsaber = Accessory::factory()
        ->forLocation(['name' => 'Jedi Temple'])
        ->create();

    $mail = new CheckoutAccessoryMail($lightsaber, $han, User::factory()->create(), null, null);

    $mail->assertDontSeeInText(trans('general.location'));
});
