<?php

use App\Enums\CheckoutRequestState;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CalendarEvent;
use App\Models\CheckoutRequest;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\User;

use function Pest\Laravel\assertDatabaseHas;
use function Pest\Laravel\assertDatabaseMissing;

function assertHasCalendarEvent(CheckoutRequest $request): void
{
    assertDatabaseHas('calendar_events', [
        'source_type' => CheckoutRequest::class,
        'source_id' => $request->id,
        'source_field' => 'calendar_start',
    ]);
}

function assertMissingCalendarEvent(CheckoutRequest $request): void
{
    // CalendarEvent uses SoftDeletes, so the trait's sync path
    // soft-deletes the row when calendar_start resolves to null
    // (state != pending). Assert the live row is gone, not the
    // trashed one, matching how CalendarEventsSyncTest checks
    // the soft-delete lifecycle.
    assertDatabaseMissing('calendar_events', [
        'source_type' => CheckoutRequest::class,
        'source_id' => $request->id,
        'source_field' => 'calendar_start',
        'deleted_at' => null,
    ]);
}

/**
 * A canceled CheckoutRequest must stop showing up on the reservation
 * calendar. The HasCalendarEvents trait keys off the model's updated
 * event, and the previous cancel paths (user-initiated via
 * Requestable::cancelRequest and archive-time via the observer
 * saveQuietly cleanup) both bypassed Eloquent events, leaving the
 * calendar_events row behind with the Pending-state start/end dates.
 */
test('user initiated cancel removes calendar event', function () {
    $user = User::factory()->create();
    $asset = Asset::factory()->create();
    $request = CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
        'start_date' => now()->subDay(),
        'end_date' => now()->addDays(3),
    ]);

    assertHasCalendarEvent($request);

    $affected = $asset->cancelRequest($user->id);

    expect($affected)->toBe(1);
    expect($request->fresh()->state)->toBe(CheckoutRequestState::Canceled);
    assertMissingCalendarEvent($request);
});

test('cancel and sync on the request removes calendar event', function () {
    $request = CheckoutRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'requestable_id' => Asset::factory()->create()->id,
        'requestable_type' => Asset::class,
        'start_date' => now(),
        'end_date' => now()->addDay(),
    ]);

    assertHasCalendarEvent($request);

    $request->cancelAndSync();

    expect($request->fresh()->state)->toBe(CheckoutRequestState::Canceled);
    expect($request->fresh()->canceled_at)->not->toBeNull();
    assertMissingCalendarEvent($request);
});

test('archiving an accessory removes calendar events for its requests', function () {
    $accessory = Accessory::factory()->create();
    $user = User::factory()->create();

    // Requestable::openRequests reads request rows joined through
    // the accessory's own HasMany to CheckoutRequest, so building
    // the request via factory with a direct morph pointer is enough.
    $request = CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $accessory->id,
        'requestable_type' => Accessory::class,
        'start_date' => now(),
        'end_date' => now()->addWeek(),
    ]);

    assertHasCalendarEvent($request);

    $accessory->update(['archived' => 1]);

    expect($request->fresh()->state)->toBe(CheckoutRequestState::Canceled);
    assertMissingCalendarEvent($request);
});

test('deleting a consumable removes calendar events for its requests', function () {
    $consumable = Consumable::factory()->create();
    $user = User::factory()->create();

    $request = CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $consumable->id,
        'requestable_type' => Consumable::class,
        'start_date' => now(),
        'end_date' => now()->addWeek(),
    ]);

    assertHasCalendarEvent($request);

    $consumable->delete();

    expect($request->fresh()->state)->toBe(CheckoutRequestState::Canceled);
    assertMissingCalendarEvent($request);
});

test('archiving a component removes calendar events for its requests', function () {
    $component = Component::factory()->create();
    $user = User::factory()->create();

    $request = CheckoutRequest::factory()->create([
        'user_id' => $user->id,
        'requestable_id' => $component->id,
        'requestable_type' => Component::class,
        'start_date' => now(),
        'end_date' => now()->addWeek(),
    ]);

    assertHasCalendarEvent($request);

    $component->update(['archived' => 1]);

    expect($request->fresh()->state)->toBe(CheckoutRequestState::Canceled);
    assertMissingCalendarEvent($request);
});

test('reconcile migration cleans up pre existing stale rows', function () {
    // Simulate the historical bug: a terminal CheckoutRequest row
    // with a live calendar_events entry still pointing at it.
    $request = CheckoutRequest::factory()->create([
        'user_id' => User::factory()->create()->id,
        'requestable_id' => Asset::factory()->create()->id,
        'requestable_type' => Asset::class,
        'start_date' => now(),
        'end_date' => now()->addDay(),
    ]);

    assertHasCalendarEvent($request);

    // Push the request into terminal state via query builder so
    // the HasCalendarEvents observer does not fire, matching the
    // pre-fix cancel path. The calendar_events row survives.
    CheckoutRequest::query()
        ->where('id', $request->id)
        ->update([
            'state' => CheckoutRequestState::Canceled->value,
            'canceled_at' => now(),
        ]);

    assertHasCalendarEvent($request);

    // Re-run the one-shot reconcile migration.
    $migration = include database_path('migrations/2026_10_29_140345_purge_stale_calendar_events_for_terminal_checkout_requests.php');
    $migration->up();

    assertMissingCalendarEvent($request);
});
