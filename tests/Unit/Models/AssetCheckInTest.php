<?php

namespace Tests\Unit\Models;

use App\Events\CheckoutableCheckedIn;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\Event;

test('disassociates the assignee', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create();

    expect($asset->checkIn(User::factory()->create()))->toBeTrue();

    $fresh = $asset->fresh();
    expect($fresh->assigned_to)->toBeNull();
    expect($fresh->assigned_type)->toBeNull();
});

test('clears expected checkin and sets last checkin', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create([
        'expected_checkin' => now()->addDays(7),
    ]);

    $asset->checkIn(User::factory()->create());

    $fresh = $asset->fresh();
    expect($fresh->expected_checkin)->toBeNull();
    expect($fresh->last_checkin)->not->toBeNull();
});

test('clears accepted flag', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create(['accepted' => 'accepted']);

    $asset->checkIn(User::factory()->create());

    expect($asset->fresh()->accepted)->toBeNull();
});

test('resets location to rtd location by default', function () {
    $rtdLocation = Location::factory()->create();
    $elsewhere = Location::factory()->create();
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create([
        'rtd_location_id' => $rtdLocation->id,
        'location_id' => $elsewhere->id,
    ]);

    $asset->checkIn(User::factory()->create());

    expect($asset->fresh()->location_id)->toBe($rtdLocation->id);
});

test('explicit location override wins over rtd reset', function () {
    $rtdLocation = Location::factory()->create();
    $override = Location::factory()->create();
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create([
        'rtd_location_id' => $rtdLocation->id,
    ]);

    $asset->checkIn(User::factory()->create(), null, null, $override->id);

    expect($asset->fresh()->location_id)->toBe($override->id);
});

test('update default location true rewrites rtd too', function () {
    $rtdLocation = Location::factory()->create();
    $override = Location::factory()->create();
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create([
        'rtd_location_id' => $rtdLocation->id,
    ]);

    $asset->checkIn(User::factory()->create(), null, null, $override->id, true);

    $fresh = $asset->fresh();
    expect($fresh->location_id)->toBe($override->id);
    expect($fresh->rtd_location_id)->toBe($override->id);
});

test('releases all assigned license seats', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create();
    $license = License::factory()->create();
    $seatA = LicenseSeat::factory()->create([
        'license_id' => $license->id,
        'asset_id' => $asset->id,
        'assigned_to' => $user->id,
    ]);
    $seatB = LicenseSeat::factory()->create([
        'license_id' => $license->id,
        'asset_id' => $asset->id,
        'assigned_to' => $user->id,
    ]);

    $asset->checkIn(User::factory()->create());

    expect($seatA->fresh()->assigned_to)->toBeNull();
    expect($seatB->fresh()->assigned_to)->toBeNull();
});

test('deletes pending acceptances', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($user)->create();
    $acceptance = CheckoutAcceptance::factory()->pending()->create([
        'checkoutable_type' => Asset::class,
        'checkoutable_id' => $asset->id,
        'assigned_to_id' => $user->id,
    ]);

    $asset->checkIn(User::factory()->create());

    expect(CheckoutAcceptance::find($acceptance->id))->toBeNull();
});

test('fires checked in event with target and actor', function () {
    Event::fake([CheckoutableCheckedIn::class]);

    $target = User::factory()->create();
    $actor = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($target)->create();

    $asset->checkIn($actor, 'custom note');

    Event::assertDispatched(CheckoutableCheckedIn::class, function (CheckoutableCheckedIn $event) use ($asset, $target, $actor) {
        return $event->checkoutable->id === $asset->id
            && $event->checkedOutTo->id === $target->id
            && $event->checkedInBy->id === $actor->id
            && $event->note === 'custom note';
    });
});

test('actor defaults to authenticated user when null', function () {
    Event::fake([CheckoutableCheckedIn::class]);
    $actor = User::factory()->create();
    $this->actingAs($actor);

    $target = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($target)->create();

    $asset->checkIn();

    Event::assertDispatched(CheckoutableCheckedIn::class, fn ($e) => $e->checkedInBy->id === $actor->id);
});
