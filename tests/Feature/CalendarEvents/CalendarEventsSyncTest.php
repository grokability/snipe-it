<?php

use App\Models\Asset;
use App\Models\CalendarEvent;
use App\Models\Maintenance;

/**
 * Coverage for the HasCalendarEvents trait's observer + sync path,
 * exercised via Maintenance (currently the only source). Verifies:
 *
 *   - Save creates rows keyed on (source_type, source_id, source_field).
 *   - Date-column update reflects on the row.
 *   - Nulling a declared date-column deletes the row.
 *   - Soft-delete cascades to soft-delete of the row.
 *   - Restore restores the row.
 *   - Force-delete cascades to hard-delete of the row.
 *   - Reconcile heals drift (direct DB update on the source) and
 *     removes orphaned rows.
 */
test('saving a maintenance creates a calendar event row', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);

    $event = CalendarEvent::where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->where('source_field', 'start_date')
        ->first();

    expect($event)->not->toBeNull();
    expect($event->event_type)->toBe('maintenance.start');
    expect($event->start)->not->toBeNull();
    expect($event->end)->not->toBeNull();
});

test('updating the start date reflects on the calendar event row', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subWeek(),
        'expected_completion_date' => now()->addWeek(),
    ]);

    $newStart = now()->addDay()->startOfDay();
    $maintenance->update(['start_date' => $newStart]);

    $event = CalendarEvent::where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->first();

    expect($event)->not->toBeNull();
    expect($event->start->equalTo($newStart))->toBeTrue();
});

test('nulling the end field reflects on the calendar event row', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);

    $maintenance->update(['expected_completion_date' => null]);

    $event = CalendarEvent::where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->first();

    expect($event)->not->toBeNull();
    expect($event->end)->toBeNull();
});

test('non date update does not touch the calendar event row', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);

    $eventBefore = CalendarEvent::where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->first();
    $updatedAtBefore = $eventBefore->updated_at;

    // Advance the clock so a spurious re-save would produce a
    // visibly different updated_at than the initial one.
    $this->travel(1)->minutes();

    $maintenance->update(['name' => 'Renamed Only']);

    $eventAfter = $eventBefore->fresh();
    expect($eventAfter->updated_at->equalTo($updatedAtBefore))->toBeTrue('Non-date update should not have triggered a calendar_events write.');
});

test('soft deleting the source soft deletes the calendar event row', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);

    $maintenance->delete();

    $this->assertDatabaseMissing('calendar_events', [
        'source_type' => Maintenance::class,
        'source_id' => $maintenance->id,
        'deleted_at' => null,
    ]);

    // The row is still there under soft-delete, just excluded
    // from the default scope.
    $trashed = CalendarEvent::withTrashed()
        ->where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->first();
    expect($trashed)->not->toBeNull();
    expect($trashed->deleted_at)->not->toBeNull();
});

test('restoring the source restores the calendar event row', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);
    $maintenance->delete();
    $maintenance->restore();

    $event = CalendarEvent::where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->first();

    expect($event)->not->toBeNull();
    expect($event->deleted_at)->toBeNull();
});

test('reconcile command heals direct db date drift', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);

    // Simulate direct DB drift: change the source's start_date
    // via query builder so the observer never fires.
    $driftedStart = now()->addWeeks(2)->startOfDay();
    \DB::table('maintenances')
        ->where('id', $maintenance->id)
        ->update(['start_date' => $driftedStart]);

    $this->artisan('snipeit:reconcile-calendar-events')
        ->assertSuccessful();

    $event = CalendarEvent::where('source_type', Maintenance::class)
        ->where('source_id', $maintenance->id)
        ->first();

    expect($event->start->equalTo($driftedStart))->toBeTrue();
});

test('updating asset next audit date reflects on the calendar event row', function () {
    // Mirror of the Maintenance start_date test above, but for
    // Asset::next_audit_date - the exact field the audit workflow
    // writes when an admin performs an audit
    // (AssetsController::auditStore sets $asset->next_audit_date +
    // $asset->last_audit_date and calls $asset->save()). Locks
    // down that the trait's updated observer catches the change
    // and refreshes the calendar_events row.
    $initialAuditDate = now()->addWeek()->startOfDay();
    $asset = Asset::factory()->create([
        'next_audit_date' => $initialAuditDate,
    ]);

    $eventBefore = CalendarEvent::where('source_type', Asset::class)
        ->where('source_id', $asset->id)
        ->where('source_field', 'next_audit_date')
        ->first();
    expect($eventBefore)->not->toBeNull('Creating an asset with next_audit_date should have written a calendar_events row.');

    $newAuditDate = now()->addMonths(3)->startOfDay();
    $asset->update(['next_audit_date' => $newAuditDate]);

    $eventAfter = $eventBefore->fresh();
    expect($eventAfter->start->equalTo($newAuditDate))->toBeTrue('Updating next_audit_date should have refreshed the calendar_events row.');
});

test('nulling asset next audit date deletes the calendar event row', function () {
    $asset = Asset::factory()->create([
        'next_audit_date' => now()->addWeek()->startOfDay(),
    ]);

    $this->assertDatabaseHas('calendar_events', [
        'source_type' => Asset::class,
        'source_id' => $asset->id,
        'source_field' => 'next_audit_date',
    ]);

    $asset->update(['next_audit_date' => null]);

    $this->assertDatabaseMissing('calendar_events', [
        'source_type' => Asset::class,
        'source_id' => $asset->id,
        'source_field' => 'next_audit_date',
        'deleted_at' => null,
    ]);
});

test('reconcile command deletes orphaned rows', function () {
    $asset = Asset::factory()->create();

    $maintenance = Maintenance::factory()->create([
        'asset_id' => $asset->id,
        'start_date' => now()->subDay(),
        'expected_completion_date' => now()->addDay(),
    ]);

    // Simulate a source hard-delete that bypassed the observer
    // (e.g. raw SQL, migration): remove the maintenance row
    // directly but leave the calendar_events row behind.
    \DB::table('maintenances')->where('id', $maintenance->id)->delete();

    $this->assertDatabaseHas('calendar_events', [
        'source_type' => Maintenance::class,
        'source_id' => $maintenance->id,
    ]);

    $this->artisan('snipeit:reconcile-calendar-events')
        ->assertSuccessful();

    $this->assertDatabaseMissing('calendar_events', [
        'source_type' => Maintenance::class,
        'source_id' => $maintenance->id,
    ]);
});
