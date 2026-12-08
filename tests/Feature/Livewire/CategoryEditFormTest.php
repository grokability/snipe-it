<?php

use App\Livewire\CategoryEditForm;
use Livewire\Livewire;

test('the component can render', function () {
    Livewire::test(CategoryEditForm::class, [
        'sendCheckInEmail' => true,
        'useDefaultEula' => true,
    ])->assertStatus(200);
});

test('eula field enabled on load when not using default eula', function () {
    Livewire::test(CategoryEditForm::class, [
        'sendCheckInEmail' => false,
        'eulaText' => '',
        'useDefaultEula' => false,
    ])->assertSet('eulaTextDisabled', false);
});
