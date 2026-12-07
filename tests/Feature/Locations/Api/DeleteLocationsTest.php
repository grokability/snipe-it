<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Location;
use App\Models\User;

test('requires permission', function () {
    $location = Location::factory()->create();

    $this->actingAsForApi(User::factory()->create())
        ->deleteJson(route('api.locations.destroy', $location))
        ->assertForbidden();

    $this->assertNotSoftDeleted($location);
});

test('error returned via api if location does not exist', function () {
    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', 'invalid-id'))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
});

test('error returned via api if location is already deleted', function () {
    $location = Location::factory()->deleted()->create();
    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
});

test('disallow location deletion via api if still has people', function () {
    $location = Location::factory()->create();
    User::factory()->count(5)->create(['location_id' => $location->id]);

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
    $this->assertNotSoftDeleted($location);
});

test('disallow location deletion via api if still has child locations', function () {
    $parent = Location::factory()->create();
    Location::factory()->count(5)->create(['parent_id' => $parent->id]);
    expect($parent->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $parent->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
    $this->assertNotSoftDeleted($parent);
});

test('disallow location deletion via api if still has assets assigned', function () {
    $location = Location::factory()->create();
    Asset::factory()->count(5)->assignedToLocation($location)->create();

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
    $this->assertNotSoftDeleted($location);
});

test('disallow location deletion via api if still has assets as location', function () {
    $location = Location::factory()->create();
    Asset::factory()->count(5)->create(['location_id' => $location->id]);

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
    $this->assertNotSoftDeleted($location);
});

test('disallow location deletion via api if still has consumables as location', function () {
    $location = Location::factory()->create();
    Consumable::factory()->count(5)->create(['location_id' => $location->id]);

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
    $this->assertNotSoftDeleted($location);
});

test('disallow location deletion via api if still has components as location', function () {
    $location = Location::factory()->create();
    Component::factory()->count(5)->create(['location_id' => $location->id]);

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();

    $this->assertNotSoftDeleted($location);
});

test('disallow location deletion via api if still has accessories assigned', function () {
    $location = Location::factory()->create();
    Accessory::factory()->count(5)->checkedOutToLocation($location)->create();

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();
    $this->assertNotSoftDeleted($location);
});

test('disallow location deletion via api if still has accessories as location', function () {
    $location = Location::factory()->create();
    Accessory::factory()->count(5)->create(['location_id' => $location->id]);

    expect($location->isDeletable())->toBeFalse();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatus(200)
        ->assertStatusMessageIs('error')
        ->json();

    $this->assertNotSoftDeleted($location);
});

test('can delete location', function () {
    $location = Location::factory()->create();

    $this->actingAsForApi(User::factory()->deleteLocations()->create())
        ->deleteJson(route('api.locations.destroy', $location->id))
        ->assertOk()
        ->assertStatusMessageIs('success');

    $this->assertSoftDeleted($location);
});
