<?php

use App\Models\User;

/**
 * Coverage for the calendar page's controller-level gate. The web
 * controller's base check is "can the viewer view AT LEAST ONE of
 * the HasCalendarEvents source models" (Asset, License, User,
 * Maintenance) rather than a hardcoded view-Asset. That means a
 * license-only or user-only admin should be able to render the
 * calendar page shell and get their relevant events via the
 * companion API. These tests lock that behavior down.
 */
test('page renders', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('calendar.index'))
        ->assertOk();
});

test('requires permission', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('calendar.index'))
        ->assertForbidden();
});

test('asset only viewer can render the page', function () {
    $this->actingAs(User::factory()->viewAssets()->create())
        ->get(route('calendar.index'))
        ->assertOk();
});

test('license only viewer can render the page', function () {
    // A user whose only calendar-relevant permission is view
    // Licenses should still land on the page shell. Per-row
    // filtering in the API endpoint drops the non-license events
    // downstream; the page-level gate should not lock them out.
    $this->actingAs(User::factory()->viewLicenses()->create())
        ->get(route('calendar.index'))
        ->assertOk();
});

test('user only viewer can render the page', function () {
    $this->actingAs(User::factory()->viewUsers()->create())
        ->get(route('calendar.index'))
        ->assertOk();
});
