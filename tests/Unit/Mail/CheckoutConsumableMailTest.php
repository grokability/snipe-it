<?php

namespace Tests\Unit\Mail;

use App\Mail\CheckoutConsumableMail;
use App\Models\Consumable;
use App\Models\User;

test('shows location of user consumable was checked out to', function () {
    $luke = User::factory()
        ->forLocation(['name' => 'Tatooine'])
        ->create();

    $rationPack = Consumable::factory()->create();

    $mail = new CheckoutConsumableMail($rationPack, $luke, User::factory()->create(), null, null);

    $mail->assertSeeInOrderInText([trans('general.location'), 'Tatooine']);
});

test('does not show location when user has no location', function () {
    $han = User::factory()->create(['location_id' => null]);
    $rationPack = Consumable::factory()->create();

    $mail = new CheckoutConsumableMail($rationPack, $han, User::factory()->create(), null, null);

    $mail->assertDontSeeInText(trans('general.location'));
});
