<?php

use App\Http\Transformers\CalendarEventsTransformer;
use App\Models\Asset;
use App\Models\CalendarEvent;

/**
 * Coverage for Asset::calendarEventDefinitions() specifically. The
 * shared HasCalendarEvents behavior (observer wiring, soft-delete
 * cascade, reconcile) is covered by CalendarEventsSyncTest against
 * Maintenance. This file pins the Asset-side entries and the
 * per-entry all_day semantics.
 *
 * Notable: last_checkout publishes as a NON all-day event because
 * checkouts happen at a specific moment in time. Every other Asset
 * event type is a date-only obligation (audit_due, expected_checkin,
 * eol, warranty_expiration) and stays all-day.
 */
test('setting last checkout publishes asset checkout calendar event', function () {
    $checkoutAt = now()->setTime(14, 30, 0);
    $asset = Asset::factory()->create([
        'last_checkout' => $checkoutAt,
    ]);

    $event = CalendarEvent::where('source_type', Asset::class)
        ->where('source_id', $asset->id)
        ->where('source_field', 'last_checkout')
        ->first();

    expect($event)->not->toBeNull();
    expect($event->event_type)->toBe('asset.checkout');
    expect($event->start->equalTo($checkoutAt))->toBeTrue();
});

test('asset checkout event renders with time of day not all day', function () {
    // The transformer reads all_day directly from
    // calendarEventDefinitions() at render time. Since checkouts
    // happen at a specific moment, the event should surface with
    // an ISO 8601 timestamp (time-of-day) rather than a date-only
    // string. Every other Asset event stays all-day.
    $checkoutAt = now()->setTime(9, 15, 0);
    $asset = Asset::factory()->create([
        'last_checkout' => $checkoutAt,
    ]);

    $row = CalendarEvent::where('source_type', Asset::class)
        ->where('source_id', $asset->id)
        ->where('source_field', 'last_checkout')
        ->first();

    $transformed = (new CalendarEventsTransformer)->transformCalendarEvents(
        [$row],
        [Asset::class => Asset::query()->whereKey($asset->id)->get()->keyBy('id')],
    );

    expect($transformed)->toHaveCount(1);
    expect($transformed[0]['allDay'])->toBeFalse('asset.checkout should render as a specific-time event, not all-day.');
    $this->assertStringContainsString(
        'T',
        (string) $transformed[0]['start'],
        'A non-all-day event should serialize its start as an ISO 8601 timestamp with a time component.'
    );
});

test('setting expected checkin still publishes all day calendar event', function () {
    // Positive-side regression guard for the four all-day Asset
    // event types. If a future edit accidentally flips one of
    // these to non-all-day (or drops it entirely), the calendar
    // will change shape and this test catches it.
    $asset = Asset::factory()->create([
        'expected_checkin' => now()->addDays(7),
    ]);

    $row = CalendarEvent::where('source_type', Asset::class)
        ->where('source_id', $asset->id)
        ->where('source_field', 'expected_checkin')
        ->first();

    expect($row)->not->toBeNull();
    expect($row->event_type)->toBe('asset.expected_checkin');

    $transformed = (new CalendarEventsTransformer)->transformCalendarEvents(
        [$row],
        [Asset::class => Asset::query()->whereKey($asset->id)->get()->keyBy('id')],
    );

    expect($transformed[0]['allDay'])->toBeTrue('expected_checkin should render as an all-day event because it represents a date-only obligation.');
});

test('setting next audit date still publishes all day calendar event', function () {
    $asset = Asset::factory()->create([
        'next_audit_date' => now()->addDays(30),
    ]);

    $row = CalendarEvent::where('source_type', Asset::class)
        ->where('source_id', $asset->id)
        ->where('source_field', 'next_audit_date')
        ->first();

    expect($row)->not->toBeNull();
    expect($row->event_type)->toBe('asset.audit_due');

    $transformed = (new CalendarEventsTransformer)->transformCalendarEvents(
        [$row],
        [Asset::class => Asset::query()->whereKey($asset->id)->get()->keyBy('id')],
    );

    expect($transformed[0]['allDay'])->toBeTrue();
});
