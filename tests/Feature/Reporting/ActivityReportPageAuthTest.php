<?php

use App\Models\User;

/**
 * Page-access + endpoint-target + breadcrumb tests for the
 * reports/activity page. The report page is reachable by two
 * viewer classes with different UI:
 *   - reports.view holders get the full page with the general
 *     search / filter / sort endpoint.
 *   - Scoped viewers (canViewUsersAndCheckoutables, no reports.view)
 *     arrive through the dashboard Recent Activity widget's View-all
 *     button, land on the same template with admin-shaped UI stripped,
 *     and read from the narrow api.dashboard.activity endpoint.
 *
 * CSV export path lives in ActivityReportCsvExportTest so this file
 * stays under PHPMD's per-class method threshold.
 */
test('permissionless user is forbidden', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('reports.activity'))
        ->assertForbidden();
});

test('reports view holder reaches page', function () {
    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports.activity'))
        ->assertOk();
});

test('scoped viewer reaches page', function () {
    $this->actingAs(User::factory()->viewComponents()->create())
        ->get(route('reports.activity'))
        ->assertOk();
});

test('scoped viewer page points at narrow dashboard endpoint', function () {
    $this->actingAs(User::factory()->viewComponents()->create())
        ->get(route('reports.activity'))
        ->assertOk()
        ->assertSee(route('api.dashboard.activity'))
        ->assertDontSee(route('api.activity.index'));
});

test('reports view holder page points at general endpoint', function () {
    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports.activity'))
        ->assertOk()
        ->assertSee(route('api.activity.index'));
});

test('scoped viewer breadcrumb does not link to reports index', function () {
    // reports.index is admin-shaped. A scoped viewer's activity
    // report breadcrumb must not include a "Reports" crumb whose
    // link would 403 on click. Uses the URL with the closing "
    // so plain substring assertions don't collide with the
    // reports.activity URL (which contains reports.index's URL
    // as a prefix).
    $this->actingAs(User::factory()->viewComponents()->create())
        ->get(route('reports.activity'))
        ->assertOk()
        ->assertDontSee(route('reports.index').'"', false);
});

test('reports view holder breadcrumb links to reports index', function () {
    $this->actingAs(User::factory()->canViewReports()->create())
        ->get(route('reports.activity'))
        ->assertOk()
        ->assertSee(route('reports.index').'"', false);
});
