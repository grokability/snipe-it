<?php

namespace Tests\Unit\Models;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\User;

test('it returns only items with pending acceptances for the user', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();

    $pendingAssetAcceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($user, 'assignedTo')
        ->create();

    $pendingAccessoryAcceptance = CheckoutAcceptance::factory()
        ->forAccessory()
        ->pending()
        ->for($user, 'assignedTo')
        ->create();

    CheckoutAcceptance::factory()
        ->accepted()
        ->for($user, 'assignedTo')
        ->create();

    CheckoutAcceptance::factory()
        ->pending()
        ->for($otherUser, 'assignedTo')
        ->create();

    $items = $user->getAssignedItemsWithPendingAcceptance();

    expect($items)->toHaveCount(2);
    expect($items->contains(fn ($item) => $item instanceof Asset && $item->is($pendingAssetAcceptance->checkoutable)))->toBeTrue();
    expect($items->contains(fn ($item) => $item instanceof Accessory && $item->is($pendingAccessoryAcceptance->checkoutable)))->toBeTrue();
});

test('it returns unique items when multiple pending acceptances exist for the same item', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->create();

    CheckoutAcceptance::factory()
        ->pending()
        ->for($asset, 'checkoutable')
        ->for($user, 'assignedTo')
        ->create();

    CheckoutAcceptance::factory()
        ->pending()
        ->for($asset, 'checkoutable')
        ->for($user, 'assignedTo')
        ->create();

    $items = $user->getAssignedItemsWithPendingAcceptance();

    expect($items)->toHaveCount(1);
    expect($items->first() instanceof Asset)->toBeTrue();
    expect($items->first()->is($asset))->toBeTrue();
});
