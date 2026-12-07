<?php

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Consumable;
use App\Models\Location;
use App\Models\User;

test('requires permission', function () {
    $this->actingAs(User::factory()->create())
        ->delete(route('locations.destroy', Location::factory()->create()))
        ->assertForbidden();
});

test('can delete location', function () {
    $location = Location::factory()->create();

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('success')
        ->assertStatus(302)
        ->assertRedirect(route('locations.index'));

    $this->assertSoftDeleted($location);
});

test('cannot delete location with assets as location', function () {
    $location = Location::factory()->create();
    Asset::factory()->count(5)->create(['location_id' => $location->id]);

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($location);
});

test('cannot delete location with assets assigned', function () {
    $location = Location::factory()->create();
    Asset::factory()->count(5)->assignedToLocation($location)->create();

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($location);
});

test('cannot delete location with children', function () {
    $parent = Location::factory()->create();
    Location::factory()->count(5)->create(['parent_id' => $parent->id]);

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $parent))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($parent);
});

test('cannot delete location with consumable as location', function () {
    $location = Location::factory()->create();
    Consumable::factory()->count(5)->create(['location_id' => $location->id]);

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($location);
});

test('cannot delete location with accessories assigned', function () {
    $location = Location::factory()->create();
    Accessory::factory()->count(5)->checkedOutToLocation($location)->create();

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($location);
});

test('cannot delete location with accessories as location', function () {
    $location = Location::factory()->create();
    Accessory::factory()->count(5)->create(['location_id' => $location->id]);

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($location);
});

test('cannot delete location with people', function () {
    $location = Location::factory()->create();
    User::factory()->count(5)->create(['location_id' => $location->id]);

    $this->actingAs(User::factory()->deleteLocations()->create())
        ->delete(route('locations.destroy', $location))
        ->assertStatus(302)
        ->assertRedirectToRoute('locations.index')
        ->assertSessionHas('error');

    $this->assertNotSoftDeleted($location);
});
