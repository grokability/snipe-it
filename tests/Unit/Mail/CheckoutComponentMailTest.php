<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckoutComponentMail;
use App\Models\Asset;
use App\Models\Component;
use App\Models\User;

test('shows location of asset component was checked out to', function () {
    $han = User::factory()->create();

    $millenniumFalcon = Asset::factory()
        ->forLocation(['name' => 'Cloud City'])
        ->assignedToUser($han)
        ->create();

    $hyperdriveMotivator = Component::factory()
        ->forLocation(['name' => 'Mos Eisley'])
        ->create();

    $mail = new CheckoutComponentMail($hyperdriveMotivator, $millenniumFalcon, User::factory()->create(), null, null);

    $mail->assertSeeInOrderInText([trans('general.location'), 'Cloud City']);
    $mail->assertDontSeeInText('Mos Eisley');
});

test('does not show location when asset has no location', function () {
    $han = User::factory()->create();

    $millenniumFalcon = Asset::factory()
        ->assignedToUser($han)
        ->create(['location_id' => null]);

    $hyperdriveMotivator = Component::factory()
        ->forLocation(['name' => 'Mos Eisley'])
        ->create();

    $mail = new CheckoutComponentMail($hyperdriveMotivator, $millenniumFalcon, User::factory()->create(), null, null);

    $mail->assertDontSeeInText(trans('general.location'));
});
