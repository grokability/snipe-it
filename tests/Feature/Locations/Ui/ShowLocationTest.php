<?php

use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('page renders', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.show', Location::factory()->create()))
        ->assertOk();
});

test('denies access to regular user', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('locations.show', Location::factory()->create()))
        ->assertStatus(403)
        ->assertForbidden();
});

test('denies print access to regular user', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('locations.print_all_assigned', Location::factory()->create()))
        ->assertStatus(403)
        ->assertForbidden();
});

test('page renders for super admin', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.print_all_assigned', Location::factory()->create()))
        ->assertOk();
});

test('print all assigned renders accessory name for location checkouts', function () {
    // Regression guard for #19093: Location::assignedAccessories()
    // is a morphMany onto accessories_checkout, so the collection
    // items are AccessoryCheckout instances, not Accessory. The
    // print template used to read $checkout->name (which doesn't
    // exist on AccessoryCheckout) and quietly produced blank rows.
    // Reach through ->accessory to render the real attributes.
    $location = Location::factory()->create();
    $accessory = \App\Models\Accessory::factory()->create([
        'name' => 'DistinctBluetoothMouse-19093',
        'model_number' => 'MDL-19093',
    ]);
    \App\Models\AccessoryCheckout::factory()->create([
        'accessory_id' => $accessory->id,
        'assigned_to' => $location->id,
        'assigned_type' => Location::class,
    ]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.print_all_assigned', $location))
        ->assertOk()
        ->assertSee('DistinctBluetoothMouse-19093')
        ->assertSee('MDL-19093');
});

test('show page includes parent location breadcrumb hierarchy', function () {
    $grandparent = Location::factory()->create(['name' => 'Grandparent Breadcrumb Location']);
    $parent = Location::factory()->create([
        'name' => 'Parent Breadcrumb Location',
        'parent_id' => $grandparent->id,
    ]);
    $child = Location::factory()->create([
        'name' => 'Child Breadcrumb Location',
        'parent_id' => $parent->id,
    ]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.show', $child))
        ->assertOk()
        ->assertSeeInOrder([
            route('locations.show', $grandparent),
            route('locations.show', $parent),
            route('locations.show', $child),
        ]);
});

test('show page info panel includes parent location hierarchy without current location', function () {
    $grandparent = Location::factory()->create(['name' => 'Grandparent Info Panel Location']);
    $parent = Location::factory()->create([
        'name' => 'Parent Info Panel Location',
        'parent_id' => $grandparent->id,
    ]);
    $child = Location::factory()->create([
        'name' => 'Child Info Panel Location',
        'parent_id' => $parent->id,
    ]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.show', $child));

    $response->assertOk()
        ->assertSeeInOrder([
            route('locations.show', $grandparent),
            route('locations.show', $parent),
        ]);

    $responseContent = $response->getContent();

    $this->assertStringNotContainsString(
        '<a href="'.route('locations.show', $child).'">'.$child->display_name.'</a>',
        $responseContent
    );
});

test('print all assigned lists child locations', function () {
    $parent = Location::factory()->create(['name' => 'Print Parent Location']);
    $location = Location::factory()->create([
        'name' => 'Print Middle Location',
        'parent_id' => $parent->id,
    ]);
    Location::factory()->create(['name' => 'Print First Child Location', 'parent_id' => $location->id]);
    Location::factory()->create(['name' => 'Print Second Child Location', 'parent_id' => $location->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.print_all_assigned', $location))
        ->assertOk()
        ->assertSee('Print Parent Location')
        ->assertSee('Print First Child Location')
        ->assertSee('Print Second Child Location');
});

test('show page renders when location is in a parent cycle', function () {
    $locationA = Location::factory()->create();
    $locationB = Location::factory()->create();

    DB::table('locations')->where('id', $locationA->id)->update(['parent_id' => $locationB->id]);
    DB::table('locations')->where('id', $locationB->id)->update(['parent_id' => $locationA->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.show', $locationA))
        ->assertOk()
        ->assertSee(route('locations.show', $locationB));
});

test('print all assigned renders when location is in a parent cycle', function () {
    $locationA = Location::factory()->create();
    $locationB = Location::factory()->create();

    DB::table('locations')->where('id', $locationA->id)->update(['parent_id' => $locationB->id]);
    DB::table('locations')->where('id', $locationB->id)->update(['parent_id' => $locationA->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->get(route('locations.print_all_assigned', $locationA))
        ->assertOk();
});
