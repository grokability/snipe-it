<?php

use App\Models\User;

/**
 * Index-page authorization for /unaccepted-acceptances. The surface
 * moved out of /reports/unaccepted_assets in v8.9 and the gate
 * tightened from reports.view (plus a widened viewer carve-out) to
 * canCheckoutAtLeastOneItemType, so view-only users no longer reach
 * the page. Reporter: @ShaunNeighbourSwale (#19811).
 */
test('permission required to view unaccepted acceptances', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('unaccepted-acceptances.index'))
        ->assertForbidden();
});

test('user can list unaccepted acceptances', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('unaccepted-acceptances.index'))
        ->assertOk();
});

test('view only user cannot reach the page', function () {
    // Regression pin for the gate tightening. A user who can view
    // components but can't check anything out shouldn't reach the
    // page, since the mutating actions on it (reminder sends,
    // deletes) are what the page exists for.
    $this->actingAs(User::factory()->viewComponents()->create())
        ->get(route('unaccepted-acceptances.index'))
        ->assertForbidden();
});

test('checkout grant on any type reaches the page', function () {
    // The gate is canCheckoutAtLeastOneItemType, so a checkout-
    // on-components user can view the page even without broader
    // admin permissions.
    $this->actingAs(User::factory()->checkoutComponents()->create())
        ->get(route('unaccepted-acceptances.index'))
        ->assertOk();
});
