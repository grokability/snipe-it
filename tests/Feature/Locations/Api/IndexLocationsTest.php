<?php

use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\Fluent\AssertableJson;

test('viewing location index requires authentication', function () {
    $this->getJson(route('api.locations.index'))->assertRedirect();
});

test('viewing location index requires permission', function () {
    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.locations.index'))
        ->assertForbidden();
});

test('location index returns expected locations', function () {
    Location::factory()->count(3)->create();

    $this->actingAsForApi(User::factory()->superuser()->create())
        ->getJson(
            route('api.locations.index', [
                'sort' => 'name',
                'order' => 'asc',
                'offset' => '0',
                'limit' => '20',
            ]))
        ->assertOk()
        ->assertJsonStructure([
            'total',
            'rows',
        ])
        ->assertJson(fn (AssertableJson $json) => $json->has('rows', 3)->etc());
});

test('search matches manager name', function () {
    // Locations table shows manager as a column; before adding manager
    // to Location's $searchableRelations the search silently returned
    // nothing when typing a manager's name.
    $actor = User::factory()->superuser()->create();

    $manager = User::factory()->create(['first_name' => 'Anastasia', 'last_name' => 'Krupin']);
    $matchingLocation = Location::factory()->create(['manager_id' => $manager->id]);
    $otherLocation = Location::factory()->create();

    $ids = collect($this->actingAsForApi($actor)
        ->getJson(route('api.locations.index', ['search' => 'Anastasia']))
        ->assertOk()
        ->json('rows'))
        ->pluck('id')
        ->all();

    expect($ids)->toContain($matchingLocation->id);
    expect($ids)->not->toContain($otherLocation->id);
});

test('index row includes direct parent and children', function () {
    $grandparent = Location::factory()->create();
    $parent = Location::factory()->create(['parent_id' => $grandparent->id]);
    $child = Location::factory()->create(['parent_id' => $parent->id]);

    $rows = collect($this->actingAsForApi(User::factory()->superuser()->create())
        ->getJson(route('api.locations.index'))
        ->assertOk()
        ->json('rows'));

    $parentRow = $rows->firstWhere('id', $parent->id);

    expect($parentRow['parent']['id'])->toEqual($grandparent->id);
    expect(array_column($parentRow['children'], 'id'))->toEqual([$child->id]);
});

test('index does not crash when locations form a parent cycle', function () {
    $locationA = Location::factory()->create();
    $locationB = Location::factory()->create();

    DB::table('locations')->where('id', $locationA->id)->update(['parent_id' => $locationB->id]);
    DB::table('locations')->where('id', $locationB->id)->update(['parent_id' => $locationA->id]);

    $rows = collect($this->actingAsForApi(User::factory()->superuser()->create())
        ->getJson(route('api.locations.index'))
        ->assertOk()
        ->json('rows'));

    expect($rows->firstWhere('id', $locationB->id))->not->toBeNull();
    expect($rows->firstWhere('id', $locationA->id)['parent']['id'])->toEqual($locationB->id);
});
