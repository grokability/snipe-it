<?php

use App\Models\Company;
use App\Models\Location;

/**
 * Location::name used to enforce global uniqueness via `unique_undeleted`.
 * That blocked reasonable structures like `DC1 / Rack 1` and `DC2 / Rack 1`
 * as siblings under different parents. `unique_undeleted_in_scope` scopes
 * uniqueness to `(name, parent_id, company_id)` so children only need to
 * be unique among their own siblings within their own company.
 */
test('two children with the same name under different parents can coexist', function () {
    $dc1 = Location::factory()->create(['name' => 'DC1', 'company_id' => null]);
    $dc2 = Location::factory()->create(['name' => 'DC2', 'company_id' => null]);

    Location::factory()->create(['name' => 'Rack 1', 'parent_id' => $dc1->id, 'company_id' => null]);
    $rackUnderDc2 = Location::factory()->create(['name' => 'Rack 1', 'parent_id' => $dc2->id, 'company_id' => null]);

    expect($rackUnderDc2->exists)->toBeTrue();
    $this->assertDatabaseCount('locations', 4);
});

test('two children with the same name under the same parent still collide', function () {
    $dc1 = Location::factory()->create(['name' => 'DC1', 'company_id' => null]);
    Location::factory()->create(['name' => 'Rack 1', 'parent_id' => $dc1->id, 'company_id' => null]);

    $duplicate = new Location([
        'name' => 'Rack 1',
        'parent_id' => $dc1->id,
        'company_id' => null,
    ]);

    expect($duplicate->save())->toBeFalse('sibling name collision should still be rejected');
    expect($duplicate->getErrors()->get('name'))->not->toBeEmpty();
});

test('top level locations with the same name still collide', function () {
    Location::factory()->create(['name' => 'HQ', 'parent_id' => null, 'company_id' => null]);

    $duplicate = new Location([
        'name' => 'HQ',
        'parent_id' => null,
        'company_id' => null,
    ]);

    expect($duplicate->save())->toBeFalse('two top-level locations sharing a name should still be rejected');
});

test('top level location and a child can share a name', function () {
    // `HQ` at top level and `HQ` under some parent are in different
    // buckets (NULL parent_id vs. non-null parent_id), so they can
    // coexist per SQL uniqueness semantics.
    $parent = Location::factory()->create(['name' => 'DC1', 'parent_id' => null, 'company_id' => null]);

    $topLevelHq = Location::factory()->create(['name' => 'HQ', 'parent_id' => null, 'company_id' => null]);
    $childHq = Location::factory()->create(['name' => 'HQ', 'parent_id' => $parent->id, 'company_id' => null]);

    expect($topLevelHq->exists)->toBeTrue();
    expect($childHq->exists)->toBeTrue();
});

test('same name under different companies can coexist', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $inA = Location::factory()->create(['name' => 'HQ', 'parent_id' => null, 'company_id' => $companyA->id]);
    $inB = Location::factory()->create(['name' => 'HQ', 'parent_id' => null, 'company_id' => $companyB->id]);

    expect($inA->exists)->toBeTrue();
    expect($inB->exists)->toBeTrue();
});

test('updating a location does not conflict with itself', function () {
    // The prepareUniqueUndeletedInScopeRule trait method excludes the
    // row being edited from the collision check when the model exists.
    // Without that carve-out, save-without-name-change would falsely
    // fail on any subsequent update.
    $location = Location::factory()->create(['name' => 'Existing', 'company_id' => null]);
    $location->address = '123 Somewhere';

    expect($location->save())->toBeTrue('saving an existing location without a name collision should succeed');
});
