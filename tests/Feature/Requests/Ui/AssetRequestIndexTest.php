<?php

use App\Models\User;

test('requires permission to view asset request index', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('requests.index'))
        ->assertForbidden();
});

test('privileged user gets the shell page', function () {
    // Gate is canCheckoutAtLeastOneItemType - satisfied by checkout
    // perm on any of the five checkoutable types. viewAssets
    // alone wouldn't pass (that's the view perm, not checkout).
    $this->actingAs(User::factory()->checkoutAssets()->create())
        ->get(route('requests.index'))
        ->assertOk();
});
