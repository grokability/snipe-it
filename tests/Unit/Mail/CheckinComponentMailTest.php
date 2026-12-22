<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckinComponentMail;
use App\Models\Asset;
use App\Models\Component;
use App\Models\User;

test('shows component storage location instead of assets location', function () {
    $han = User::factory()->create();

    $millenniumFalcon = Asset::factory()
        ->forLocation(['name' => 'Cloud City'])
        ->assignedToUser($han)
        ->create();

    $hyperdriveMotivator = Component::factory()
        ->forLocation(['name' => 'Mos Eisley'])
        ->create();

    $mail = new CheckinComponentMail($hyperdriveMotivator, $millenniumFalcon, User::factory()->create(), null);

    $mail->assertSeeInOrderInText([trans('general.location'), 'Mos Eisley']);
    $mail->assertDontSeeInText('Cloud City');
});

test('does not show location when component has no location', function () {
    $han = User::factory()->create();

    $millenniumFalcon = Asset::factory()
        ->forLocation(['name' => 'Cloud City'])
        ->assignedToUser($han)
        ->create();

    $hyperdriveMotivator = Component::factory()->create(['location_id' => null]);

    $mail = new CheckinComponentMail($hyperdriveMotivator, $millenniumFalcon, User::factory()->create(), null);

    $mail->assertDontSeeInText(trans('general.location'));
});
