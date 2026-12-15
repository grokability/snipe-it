<?php

namespace Tests\Unit\Models\Consumable;

use App\Models\CheckoutAcceptance;
use App\Models\Consumable;
use App\Models\User;

function pendingAcceptanceFor(Consumable $consumable, User $user): CheckoutAcceptance
{
    return CheckoutAcceptance::factory()
        ->withoutActionLog()
        ->pending()
        ->for($user, 'assignedTo')
        ->for($consumable, 'checkoutable')
        ->create();
}

function assertAcceptanceWasSoftDeleted(CheckoutAcceptance $acceptance): void
{
    test()->assertNotNull(
        CheckoutAcceptance::withTrashed()->find($acceptance->id)?->deleted_at,
        'Expected the pending acceptance to be soft-deleted when the consumable was deleted.'
    );
}

function assertAcceptanceSurvived(CheckoutAcceptance $acceptance): void
{
    expect(CheckoutAcceptance::withTrashed()->find($acceptance->id)?->deleted_at)->toBeNull('Expected this acceptance to be left alone when the consumable was deleted.');
}

test('deleting a consumable clears its pending acceptances', function () {
    $user = User::factory()->create();
    $consumable = Consumable::factory()->requiringAcceptance()->checkedOutToUser($user)->create();

    $acceptance = pendingAcceptanceFor($consumable, $user);

    $consumable->delete();

    $this->assertSoftDeleted($consumable);
    assertAcceptanceWasSoftDeleted($acceptance);
});

test('deleting a consumable leaves other consumables acceptances alone', function () {
    $user = User::factory()->create();

    $deleted = Consumable::factory()->requiringAcceptance()->checkedOutToUser($user)->create();
    $untouched = Consumable::factory()->requiringAcceptance()->checkedOutToUser($user)->create();

    $deletedAcceptance = pendingAcceptanceFor($deleted, $user);
    $untouchedAcceptance = pendingAcceptanceFor($untouched, $user);

    $deleted->delete();

    assertAcceptanceWasSoftDeleted($deletedAcceptance);
    assertAcceptanceSurvived($untouchedAcceptance);
});

test('deleting a consumable leaves answered acceptances alone', function () {
    $user = User::factory()->create();
    $consumable = Consumable::factory()->requiringAcceptance()->checkedOutToUser($user)->create();

    $accepted = CheckoutAcceptance::factory()
        ->withoutActionLog()
        ->accepted()
        ->for($user, 'assignedTo')
        ->for($consumable, 'checkoutable')
        ->create();

    $declined = CheckoutAcceptance::factory()
        ->withoutActionLog()
        ->declined()
        ->for($user, 'assignedTo')
        ->for($consumable, 'checkoutable')
        ->create();

    $consumable->delete();

    assertAcceptanceSurvived($accepted);
    assertAcceptanceSurvived($declined);
});
