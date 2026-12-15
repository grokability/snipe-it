<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckinAccessoryMail;
use App\Models\Accessory;
use App\Models\User;

test('shows accessory storage location instead of users location', function () {
    $luke = User::factory()
        ->forLocation(['name' => 'Tatooine'])
        ->create();

    $lightsaber = Accessory::factory()
        ->forLocation(['name' => 'Jedi Temple'])
        ->create();

    $mail = new CheckinAccessoryMail($lightsaber, $luke, User::factory()->create(), null);

    $mail->assertSeeInOrderInText([trans('general.location'), 'Jedi Temple']);
    $mail->assertDontSeeInText('Tatooine');
});

test('does not show location when accessory has no location', function () {
    $luke = User::factory()
        ->forLocation(['name' => 'Tatooine'])
        ->create();

    $lightsaber = Accessory::factory()->create(['location_id' => null]);

    $mail = new CheckinAccessoryMail($lightsaber, $luke, User::factory()->create(), null);

    $mail->assertDontSeeInText(trans('general.location'));
});
