<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use Illuminate\Testing\Fluent\AssertableJson;

test('getting location list requires proper permission', function () {
    $this->actingAsForApi(User::factory()->create())
        ->getJson(route('api.locations.selectlist'))
        ->assertForbidden();
});

test('locations returned', function () {
    Location::factory()->create();

    // see the where the "view.selectlists" is defined in the AuthServiceProvider
    // for info on why "createUsers()" is used here.
    $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist'))
        ->assertOk()
        ->assertJsonStructure([
            'results',
            'pagination',
            'total_count',
            'page',
            'page_count',
        ])
        ->assertJson(fn (AssertableJson $json) => $json->has('results', 1)->etc());
});

test('location is excluded from selectlist when exclude id matches', function () {
    [$locationA, $locationB] = Location::factory()->count(2)->create();

    $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist', ['excludeId' => $locationA->id]))
        ->assertOk()
        ->assertJson(fn (AssertableJson $json) => $json->where('results', fn ($results) => collect($results)->doesntContain('id', $locationA->id) &&
                collect($results)->contains('id', $locationB->id)
        )->etc()
        );
});

test('multiple locations are excluded when exclude ids is a comma separated list', function () {
    // Used by the bulk-edit form's parent picker so a location can't
    // be picked as its own new parent (or the parent of a sibling
    // in the same batch, which would collapse the hierarchy).
    [$locationA, $locationB, $locationC] = Location::factory()->count(3)->create();

    $response = $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist', ['excludeIds' => $locationA->id.','.$locationB->id]))
        ->assertOk();

    $ids = collect($response->json('results'))->pluck('id')->all();
    expect($ids)->not->toContain($locationA->id);
    expect($ids)->not->toContain($locationB->id);
    expect($ids)->toContain($locationC->id);
});

test('exclude ids also accepts a native array', function () {
    // Belt-and-suspenders: js-data-ajax forwards data-exclude-ids as a
    // comma-separated string, but a caller building the URL by hand
    // (Postman, cURL, etc.) could pass excludeIds[] as an array.
    [$locationA, $locationB, $locationC] = Location::factory()->count(3)->create();

    $response = $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist', ['excludeIds' => [$locationA->id, $locationB->id]]))
        ->assertOk();

    $ids = collect($response->json('results'))->pluck('id')->all();
    expect($ids)->not->toContain($locationA->id);
    expect($ids)->not->toContain($locationB->id);
    expect($ids)->toContain($locationC->id);
});

test('self edit location user can fetch selectlist for profile picker', function () {
    $this->actingAsForApi(User::factory()->canEditOwnLocation()->create())
        ->getJson(route('api.locations.selectlist'))
        ->assertOk();
});

test('referer header cannot be used to bypass the view selectlists gate', function () {
    $this->actingAsForApi(User::factory()->create())
        ->withHeader('referer', route('profile'))
        ->getJson(route('api.locations.selectlist'))
        ->assertForbidden();
});

test('self edit location user sees only own company locations under fmcs location scoping', function () {
    // Under FMCS + scope_locations_fmcs, Location's CompanyableTrait +
    // global CompanyableScope filters the query by the caller's company
    // pivot. A self.edit_location-only caller from company A must not
    // see company B's locations through the profile picker.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $ownLocation = Location::factory()->create(['name' => 'ScopedOwn', 'company_id' => $companyA->id]);
    $otherLocation = Location::factory()->create(['name' => 'ScopedOther', 'company_id' => $companyB->id]);

    $actor = User::factory()->canEditOwnLocation()->forCompany($companyA->id)->create();

    $response = $this->actingAsForApi($actor)
        ->getJson(route('api.locations.selectlist'))
        ->assertOk();

    $ids = collect($response->json('results'))->pluck('id')->all();
    $this->assertContains($ownLocation->id, $ids, 'Own-company location must be visible to a self.edit_location-only caller.');
    $this->assertNotContains($otherLocation->id, $ids, 'Other-company location must not leak under FMCS + location-scoping.');
});

test('search result shows plain names without parent chain', function () {
    // Per #19398, the location dropdown reverted from the breadcrumb
    // form (`DC1 › RackA`) to plain indentation. Search results are
    // cherry-picked out of the tree so there's no depth to indent by;
    // they render as plain names and the user's search term supplies
    // the disambiguation context.
    $dc1 = Location::factory()->create(['name' => 'DC1']);
    $dc2 = Location::factory()->create(['name' => 'DC2']);
    Location::factory()->create(['name' => 'RackA', 'parent_id' => $dc1->id]);
    Location::factory()->create(['name' => 'RackB', 'parent_id' => $dc2->id]);

    $response = $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist', ['search' => 'Rack']))
        ->assertOk();

    $texts = collect($response->json('results'))->pluck('text');
    expect($texts->contains('RackA'))->toBeTrue();
    expect($texts->contains('RackB'))->toBeTrue();
});

test('search result for deeply nested match shows plain name', function () {
    // Deeper tree: HQ > DC1 > Rack 1. Only the matched leaf's name
    // renders in the search result — no ancestor chain.
    $hq = Location::factory()->create(['name' => 'HQ']);
    $dc1 = Location::factory()->create(['name' => 'DC1', 'parent_id' => $hq->id]);
    Location::factory()->create(['name' => 'Rack 1', 'parent_id' => $dc1->id]);

    $response = $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist', ['search' => 'Rack 1']))
        ->assertOk();

    $texts = collect($response->json('results'))->pluck('text');
    expect($texts->contains('Rack 1'))->toBeTrue();
});

test('search result for top level location has no prefix', function () {
    // A match at the top of the tree has no ancestors, so its text
    // should be just its own name with no leading breadcrumb.
    Location::factory()->create(['name' => 'Standalone Site']);

    $response = $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist', ['search' => 'Standalone']))
        ->assertOk();

    $texts = collect($response->json('results'))->pluck('text');
    expect($texts->contains('Standalone Site'))->toBeTrue();
});

test('unsearched dropdown uses dash indentation for nested locations', function () {
    // Pins the reverted-to-old-style dropdown display. Root shows plain
    // name, children get "-- " prefix, grandchildren "---- ", etc.
    $hq = Location::factory()->create(['name' => 'HQ']);
    $dc1 = Location::factory()->create(['name' => 'DC1', 'parent_id' => $hq->id]);
    Location::factory()->create(['name' => 'Rack 1', 'parent_id' => $dc1->id]);

    $response = $this->actingAsForApi(User::factory()->createUsers()->create())
        ->getJson(route('api.locations.selectlist'))
        ->assertOk();

    $texts = collect($response->json('results'))->pluck('text');
    expect($texts->contains('HQ'))->toBeTrue('Top-level location renders without indent prefix.');
    expect($texts->contains('-- DC1'))->toBeTrue('One-level-deep location gets a two-dash indent.');
    expect($texts->contains('---- Rack 1'))->toBeTrue('Two-levels-deep location gets a four-dash indent.');
});

/**
 * #19394 regression: under FMCS + floater mode, a company-scoped user
 * asking for locations narrowed by companyId should also see
 * null-company (floater) locations. Matches the documented "items
 * from any company can be checked out to targets with no company
 * assignment" rule that server-side canCheckoutTo already enforces.
 */
test('floater locations appear in selectlist under floater mode when narrowed by company', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->enableFloaterMode();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $companyLocation = Location::factory()->create(['name' => 'FloaterModeLocA', 'company_id' => $companyA->id]);
    $otherCompanyLocation = Location::factory()->create(['name' => 'FloaterModeLocB', 'company_id' => $companyB->id]);
    $floaterLocation = Location::factory()->create(['name' => 'FloaterModeLocNull', 'company_id' => null]);

    $actor = User::factory()->createUsers()->forCompany($companyA->id)->create();

    $response = $this->actingAsForApi($actor)
        ->getJson(route('api.locations.selectlist', ['companyId' => $companyA->id]))
        ->assertOk();

    $ids = collect($response->json('results'))->pluck('id')->all();
    $this->assertContains($companyLocation->id, $ids, 'Same-company location must be visible.');
    $this->assertContains($floaterLocation->id, $ids, 'Null-company (floater) location must be visible under floater mode.');
    $this->assertNotContains($otherCompanyLocation->id, $ids, 'Other-company location must not leak in.');
});

/**
 * #19394 negative counterpart: under FMCS + strict mode (floater OFF),
 * the companyId narrowing must stay exact — null-company locations
 * do not leak into the picker for a company-scoped caller.
 */
test('floater locations are hidden in selectlist under strict mode when narrowed by company', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $companyA = Company::factory()->create();
    $companyLocation = Location::factory()->create(['name' => 'StrictLocA', 'company_id' => $companyA->id]);
    $floaterLocation = Location::factory()->create(['name' => 'StrictLocNull', 'company_id' => null]);

    $actor = User::factory()->createUsers()->forCompany($companyA->id)->create();

    $response = $this->actingAsForApi($actor)
        ->getJson(route('api.locations.selectlist', ['companyId' => $companyA->id]))
        ->assertOk();

    $ids = collect($response->json('results'))->pluck('id')->all();
    expect($ids)->toContain($companyLocation->id);
    $this->assertNotContains($floaterLocation->id, $ids, 'Null-company location must not appear under strict mode.');
});
