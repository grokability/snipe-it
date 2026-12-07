<?php

use App\Models\Location;
use App\Models\User;

test('permission required to clone location', function () {
    $location = Location::factory()->create();

    $this->actingAs(User::factory()->create())
        ->get(route('clone/location', $location))
        ->assertForbidden();
});

test('create permission alone is not enough to clone location', function () {
    // Cloning renders the source location's data (name, address, city,
    // state, phone, manager) into the create form, so a user with only
    // locations.create (no locations.view) must be blocked.
    $location = Location::factory()->create();

    $this->actingAs(User::factory()->createLocations()->create())
        ->get(route('clone/location', $location))
        ->assertForbidden();
});

test('clone page renders for a user with clone permission set', function () {
    $location = Location::factory()->create();

    $this->actingAs(User::factory()->cloneLocations()->create())
        ->get(route('clone/location', $location))
        ->assertOk();
});
