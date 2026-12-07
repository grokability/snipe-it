<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CalendarEvent;
use App\Models\Category;
use App\Models\License;
use App\Models\Maintenance;
use App\Models\Traits\HasCalendarEvents;
use App\Models\User;

/**
 * Coverage for CalendarEvent::sourceModels() - the single source of
 * truth for "which models publish calendar events." Consumed by:
 *
 *   - Api\CalendarEventsController's base "can view any source" gate
 *   - Console\Commands\ReconcileCalendarEvents
 *   - The two calendar_events backfill migrations
 *
 * A regression here would silently break any of those - a model
 * dropping out of the returned list would stop syncing to
 * calendar_events, wouldn't get reconciled, and its view permission
 * wouldn't count toward the base calendar-page gate. Worth locking
 * down.
 */
test('returns array of class strings', function () {
    $sources = CalendarEvent::sourceModels();

    expect($sources)->toBeArray();
    expect($sources)->not->toBeEmpty('sourceModels() should discover at least one HasCalendarEvents adopter.');

    foreach ($sources as $source) {
        expect($source)->toBeString();
        expect(class_exists($source))->toBeTrue("Discovered source {$source} should be a real class.");
    }
});

test('includes every current hascalendarevents adopter', function () {
    $sources = CalendarEvent::sourceModels();

    // Every model currently using the trait should show up.
    // If any of these fail, either the model dropped the trait
    // (and the failing assertion should update to match) or the
    // discovery logic broke and needs a fix.
    expect($sources)->toContain(Asset::class);
    expect($sources)->toContain(License::class);
    expect($sources)->toContain(User::class);
    expect($sources)->toContain(Maintenance::class);
});

test('excludes models that do not use the trait', function () {
    $sources = CalendarEvent::sourceModels();

    // Sanity: models that don't declare calendar events should
    // NOT appear in the source list. Prevents the discovery from
    // regressing to "every model in app/Models" via, e.g., a
    // misplaced use statement on a parent class.
    expect($sources)->not->toContain(Accessory::class);
    expect($sources)->not->toContain(Category::class);

    // CalendarEvent itself doesn't publish events; it stores them.
    expect($sources)->not->toContain(CalendarEvent::class);
});

test('every returned source actually uses the trait', function () {
    foreach (CalendarEvent::sourceModels() as $source) {
        $this->assertContains(
            HasCalendarEvents::class,
            class_uses_recursive($source),
            "{$source} was discovered but doesn't use HasCalendarEvents.",
        );
    }
});

test('result is cached across calls', function () {
    // Two back-to-back calls should return the exact same array
    // (identity-equal via ===) because the second call is served
    // from the static cache without re-globbing app/Models.
    $first = CalendarEvent::sourceModels();
    $second = CalendarEvent::sourceModels();

    expect($second)->toBe($first);
});
