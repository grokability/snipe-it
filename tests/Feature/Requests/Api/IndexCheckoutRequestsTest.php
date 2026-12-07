<?php

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\User;

/**
 * Coverage for GET /api/v1/requests, the admin-scoped list of open
 * checkout requests. Ships as the read half of #15541 so integrators
 * can build their own approval / fulfilment UIs. Approve/deny/fulfill
 * actions are intentionally not part of this endpoint.
 */
test('requires checkout permission on at least one type', function () {
    // The queue is polymorphic - a caller with checkout perm on
    // any of the five checkoutable types is a legitimate
    // consumer for that slice of the queue (admins who can
    // fulfill accessory requests but not asset requests still
    // get to see the accessory portion). A caller with no
    // checkout perm on any type (e.g. an ordinary requester)
    // can't see the queue at all.
    $user = User::factory()->create();

    $this->actingAsForApi($user)
        ->getJson(route('api.requests.index'))
        ->assertForbidden();
});

test('non asset checkout permission gets past the endpoint gate', function () {
    // A caller who can checkout accessories but not assets must
    // not be blocked at the endpoint gate. Pre-fix the gate was
    // Asset-only, so an accessories-only admin got 403 even
    // though the queue contains accessory rows they can fulfill.
    $accessoryAdmin = User::factory()->checkoutAccessories()->create();

    $this->actingAsForApi($accessoryAdmin)
        ->getJson(route('api.requests.index'))
        ->assertOk();
});

test('rows are filtered by per type checkout permission', function () {
    // Complements the endpoint gate. A caller with only
    // checkoutAccessories sees accessory rows in the queue;
    // asset rows for the same user are filtered out because
    // they can't fulfill them.
    $accessoryAdmin = User::factory()->checkoutAccessories()->create();
    $requester = User::factory()->create();
    $accessory = \App\Models\Accessory::factory()->create();
    $asset = Asset::factory()->create();

    $accessoryRequest = CheckoutRequest::factory()->create([
        'user_id' => $requester->id,
        'requestable_id' => $accessory->id,
        'requestable_type' => \App\Models\Accessory::class,
    ]);
    $assetRequest = CheckoutRequest::factory()->create([
        'user_id' => $requester->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);

    $ids = collect(
        $this->actingAsForApi($accessoryAdmin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();

    expect($ids)->toContain($accessoryRequest->id);
    expect($ids)->not->toContain($assetRequest->id);
});

test('assetmodel rows ride on asset checkout permission', function () {
    // AssetModel requests fulfill via an asset checkout, so the
    // permission gate for those rows uses checkoutAssets. A
    // caller with checkoutAssets should see both Asset and
    // AssetModel rows; a caller without any Asset permission
    // (but with, say, checkoutAccessories) should see neither.
    $assetAdmin = User::factory()->checkoutAssets()->create();
    $accessoryOnlyAdmin = User::factory()->checkoutAccessories()->create();
    $requester = User::factory()->create();
    $model = AssetModel::factory()->create();
    $modelRequest = CheckoutRequest::factory()->create([
        'user_id' => $requester->id,
        'requestable_id' => $model->id,
        'requestable_type' => AssetModel::class,
    ]);

    $adminIds = collect(
        $this->actingAsForApi($assetAdmin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
    expect($adminIds)->toContain($modelRequest->id);

    $accessoryIds = collect(
        $this->actingAsForApi($accessoryOnlyAdmin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
    expect($accessoryIds)->not->toContain($modelRequest->id);
});

test('returns all open requests for a privileged user', function () {
    $admin = User::factory()->checkoutAssets()->create();
    $requesterA = User::factory()->create();
    $requesterB = User::factory()->create();

    $requestA = CheckoutRequest::factory()->create(['user_id' => $requesterA->id]);
    $requestB = CheckoutRequest::factory()->create(['user_id' => $requesterB->id]);

    $response = $this->actingAsForApi($admin)
        ->getJson(route('api.requests.index'))
        ->assertOk()
        ->assertJsonStructure(['total', 'rows']);

    $ids = collect($response->json('rows'))->pluck('id')->all();
    expect($ids)->toContain($requestA->id);
    expect($ids)->toContain($requestB->id);
});

test('does not return canceled requests', function () {
    // The canceled_at column is the current "closed" signal. Once
    // the v2 state machine ships this test's expectation should
    // expand to also exclude denied / expired / fulfilled rows,
    // but for today only canceled rows are filtered.
    $admin = User::factory()->checkoutAssets()->create();

    $open = CheckoutRequest::factory()->create();
    $canceled = CheckoutRequest::factory()->create(['canceled_at' => now()]);

    $ids = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();

    expect($ids)->toContain($open->id);
    expect($ids)->not->toContain($canceled->id);
});

test('response row includes requester and requestable', function () {
    // Payload contract check: enough per-row context to render a
    // "who is requesting what" UI without a follow-up round trip.
    // The admin /hardware/requested page hydrates itself from these
    // fields, so the shape doubles as internal-UI plumbing.
    $admin = User::factory()->checkoutAssets()->create();
    $requester = User::factory()->create([
        'first_name' => 'Alex',
        'last_name' => 'Requester',
        'username' => 'alexreq',
        'email' => 'alex@example.org',
    ]);
    $asset = Asset::factory()->requestable()->create();

    $request = CheckoutRequest::factory()->create([
        'user_id' => $requester->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);

    $rows = $this->actingAsForApi($admin)
        ->getJson(route('api.requests.index'))
        ->assertOk()
        ->json('rows');

    $row = collect($rows)->firstWhere('id', $request->id);

    expect($row)->not->toBeNull();
    expect($row['user']['id'])->toBe($requester->id);
    expect($row['user']['username'])->toBe('alexreq');
    expect($row['user']['url'])->toBe(route('users.show', $requester->id));
    expect($row['user']['deleted'])->toBeFalse();
    expect($row['requestable']['id'])->toBe($asset->id);
    expect($row['requestable']['type'])->toBe('Asset');
    expect($row['requestable']['url'])->toBe(route('hardware.show', $asset->id));
});

test('pending requesters column lists other open requesters for the same item', function () {
    // The admin queue's "Also Requested By" column reads this
    // field via ordersSummaryFormatter. Excluding the current
    // row's requester keeps the column meaning "who ELSE is
    // waiting on this item", so a solo request renders empty.
    $admin = User::factory()->checkoutAssets()->create();

    $asset = Asset::factory()->requestable()->create();
    $alone = User::factory()->create(['first_name' => 'Alone', 'last_name' => 'Requester']);
    $alsoA = User::factory()->create(['first_name' => 'Alsoa', 'last_name' => 'Requester']);
    $alsoB = User::factory()->create(['first_name' => 'Alsob', 'last_name' => 'Requester']);

    $soloAsset = Asset::factory()->requestable()->create();
    $soloRequest = CheckoutRequest::factory()->create([
        'user_id' => $alone->id,
        'requestable_id' => $soloAsset->id,
        'requestable_type' => Asset::class,
    ]);

    $primary = CheckoutRequest::factory()->create([
        'user_id' => $alone->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);
    CheckoutRequest::factory()->create([
        'user_id' => $alsoA->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);
    CheckoutRequest::factory()->create([
        'user_id' => $alsoB->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);

    $rows = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->keyBy('id');

    // Solo request: only requester on that item -> empty list.
    expect($rows[$soloRequest->id]['pending_requesters'])->toBe([]);

    // Contested asset: two other users besides the row's own
    // requester should be surfaced, and the row's own requester
    // must NOT appear (the sibling "Requested By" column already
    // shows them).
    $others = $rows[$primary->id]['pending_requesters'];
    expect($others)->toHaveCount(2);
    expect($others)->not->toContain($alone->display_name);
    expect($others)->toContain($alsoA->display_name);
    expect($others)->toContain($alsoB->display_name);
});

test('pending requesters excludes canceled rows', function () {
    // Canceled requests must not show up in the "also requested
    // by" list - the column is for OPEN requests only.
    $admin = User::factory()->checkoutAssets()->create();
    $asset = Asset::factory()->requestable()->create();

    $primaryRequester = User::factory()->create(['first_name' => 'Primary', 'last_name' => 'Requester']);
    $canceledRequester = User::factory()->create(['first_name' => 'Cancelled', 'last_name' => 'User']);

    $primary = CheckoutRequest::factory()->create([
        'user_id' => $primaryRequester->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
    ]);
    CheckoutRequest::factory()->create([
        'user_id' => $canceledRequester->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
        'canceled_at' => now(),
    ]);

    $rows = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->keyBy('id');

    expect($rows[$primary->id]['pending_requesters'])->toBe([]);
});

test('row exposes reservation window qty and notes when set', function () {
    // Fields feed the /requests page columns (quantity, remaining,
    // start_date, end_date, notes). All nullable, so a bare
    // "just get me one whenever" request stays clean.
    // Admin needs checkoutConsumables because the fixture
    // request targets a Consumable and the per-row checkout-
    // permission filter in the endpoint drops rows for types
    // the caller can't fulfill.
    $admin = User::factory()->checkoutConsumables()->create();
    $consumable = \App\Models\Consumable::factory()->create(['qty' => 20, 'requestable' => true]);
    $request = CheckoutRequest::factory()->create([
        'requestable_id' => $consumable->id,
        'requestable_type' => \App\Models\Consumable::class,
        'quantity' => 4,
        'start_date' => '2026-09-01',
        'end_date' => '2026-09-05',
        'notes' => 'Q3 offsite kit',
    ]);

    $row = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->firstWhere('id', $request->id);

    expect($row)->not->toBeNull();
    expect($row['quantity'])->toBe(4);
    expect($row['requestable']['remaining'])->toBe(20);
    expect($row['start_date'])->not->toBeNull();
    expect($row['end_date'])->not->toBeNull();
    expect($row['notes'])->toBe('Q3 offsite kit');
});

test('row leaves reservation fields null when unset', function () {
    $admin = User::factory()->checkoutAssets()->create();
    $request = CheckoutRequest::factory()->create();

    $row = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->firstWhere('id', $request->id);

    expect($row)->not->toBeNull();
    expect($row['start_date'])->toBeNull();
    expect($row['end_date'])->toBeNull();
    expect($row['notes'])->toBeNull();
});

test('asset requestable exposes assigned flag and action hints', function () {
    // The Blade page renders "Checkout" vs "Checkin" based on
    // whether the asset is currently checked out. The transformer
    // surfaces that as requestable.assigned + available_actions,
    // so the JS formatter can pick a button without another lookup.
    $admin = User::factory()->checkoutAssets()->create();

    $availableAsset = Asset::factory()->requestable()->create(['assigned_to' => null]);
    $availableRequest = CheckoutRequest::factory()->create([
        'requestable_id' => $availableAsset->id,
        'requestable_type' => Asset::class,
    ]);

    $assignedAsset = Asset::factory()->assignedToUser()->create();
    $assignedRequest = CheckoutRequest::factory()->create([
        'requestable_id' => $assignedAsset->id,
        'requestable_type' => Asset::class,
    ]);

    $rows = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->keyBy('id');

    expect($rows[$availableRequest->id]['requestable']['assigned'])->toBeFalse();
    expect($rows[$availableRequest->id]['available_actions']['checkout'])->toBeTrue();
    expect($rows[$availableRequest->id]['available_actions']['checkin'])->toBeFalse();

    expect($rows[$assignedRequest->id]['requestable']['assigned'])->toBeTrue();
    expect($rows[$assignedRequest->id]['available_actions']['checkout'])->toBeFalse();
    expect($rows[$assignedRequest->id]['available_actions']['checkin'])->toBeTrue();
});

test('user id filter limits results to that requesters rows', function () {
    $admin = User::factory()->checkoutAssets()->create();
    $requesterA = User::factory()->create();
    $requesterB = User::factory()->create();

    $mine = CheckoutRequest::factory()->create(['user_id' => $requesterA->id]);
    $theirs = CheckoutRequest::factory()->create(['user_id' => $requesterB->id]);

    $ids = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index', ['user_id' => $requesterA->id]))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();

    expect($ids)->toContain($mine->id);
    expect($ids)->not->toContain($theirs->id);
});

test('fmcs hides requests for items the admin cannot see', function () {
    // Non-superuser admin in company A must not see requests
    // targeting company B's assets. Superuser bypass is covered
    // separately below.
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $adminInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
    $requesterInA = $companyA->users()->save(User::factory()->make());
    $requesterInB = $companyB->users()->save(User::factory()->make());

    $assetInA = Asset::factory()->for($companyA)->requestable()->create();
    $assetInB = Asset::factory()->for($companyB)->requestable()->create();

    $requestForA = CheckoutRequest::factory()->create([
        'user_id' => $requesterInA->id,
        'requestable_id' => $assetInA->id,
        'requestable_type' => Asset::class,
    ]);
    $requestForB = CheckoutRequest::factory()->create([
        'user_id' => $requesterInB->id,
        'requestable_id' => $assetInB->id,
        'requestable_type' => Asset::class,
    ]);

    $this->settings->enableMultipleFullCompanySupport();

    $ids = collect(
        $this->actingAsForApi($adminInA)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();

    expect($ids)->toContain($requestForA->id);
    expect($ids)->not->toContain($requestForB->id);
});

test('fmcs hides assetmodel parent requests filed by other tenants', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $adminInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
    $requesterInB = $companyB->users()->save(User::factory()->make());

    $sharedModel = AssetModel::factory()->create();

    $foreignRequest = CheckoutRequest::factory()->create([
        'user_id' => $requesterInB->id,
        'requestable_id' => $sharedModel->id,
        'requestable_type' => AssetModel::class,
        'notes' => 'CAND15-CROSS-TENANT-NOTE',
    ]);

    $this->settings->enableMultipleFullCompanySupport();

    $response = $this->actingAsForApi($adminInA)
        ->getJson(route('api.requests.index'))
        ->assertOk();

    $ids = collect($response->json('rows'))->pluck('id')->all();
    $this->assertNotContains($foreignRequest->id, $ids, 'Company A admin must not see Company B user\'s AssetModel request.');

    // Confirm the attacker-visible note never leaks into the
    // response body either, independent of the id check.
    $this->assertStringNotContainsString('CAND15-CROSS-TENANT-NOTE', $response->getContent());
});

test('fmcs floater mode surfaces null company items to scoped admins', function () {
    // Floater mode intentionally makes company_id=null items
    // visible across every company under FMCS. The old
    // /hardware/requested page relied on Company::isCurrentUserHasAccess
    // (which respects floater); this test pins that the API-based
    // migration still honors it.
    [$companyA] = Company::factory()->count(2)->create();

    $adminInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
    $floaterAsset = Asset::factory()->create(['company_id' => null]);
    $floaterRequest = CheckoutRequest::factory()->create([
        'requestable_id' => $floaterAsset->id,
        'requestable_type' => Asset::class,
    ]);

    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->enableFloaterMode();

    $ids = collect(
        $this->actingAsForApi($adminInA)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();

    expect($ids)->toContain($floaterRequest->id);
});

test('fmcs superuser sees every companys requests', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $superuser = User::factory()->superuser()->create();
    $requesterInA = $companyA->users()->save(User::factory()->make());
    $requesterInB = $companyB->users()->save(User::factory()->make());

    $requestForA = CheckoutRequest::factory()->create(['user_id' => $requesterInA->id]);
    $requestForB = CheckoutRequest::factory()->create(['user_id' => $requesterInB->id]);

    $this->settings->enableMultipleFullCompanySupport();

    $ids = collect(
        $this->actingAsForApi($superuser)
            ->getJson(route('api.requests.index'))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();

    expect($ids)->toContain($requestForA->id);
    expect($ids)->toContain($requestForB->id);
});

test('search matches across requester and requestable and notes', function () {
    // bs-table on /requests forwards its search-box value as
    // ?search=. The endpoint filters in-PHP across the fields
    // the presenter marks searchable so the search box isn't
    // silently a no-op. Two request rows share a requestable;
    // the search should isolate them by requester username,
    // requestable name, and free-text notes independently.
    $admin = User::factory()->checkoutAssets()->create();
    $alice = User::factory()->create(['username' => 'alice-search-fixture']);
    $bob = User::factory()->create(['username' => 'bob-search-fixture']);
    $asset = Asset::factory()->create(['name' => 'SearchFixtureLaptop']);

    $requestFromAlice = CheckoutRequest::factory()->create([
        'user_id' => $alice->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
        'notes' => 'quarterly-offsite',
    ]);
    $requestFromBob = CheckoutRequest::factory()->create([
        'user_id' => $bob->id,
        'requestable_id' => $asset->id,
        'requestable_type' => Asset::class,
        'notes' => 'client-demo',
    ]);

    // By requester username: only Alice's row surfaces.
    $ids = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index', ['search' => 'alice-search-fixture']))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
    expect($ids)->toContain($requestFromAlice->id);
    expect($ids)->not->toContain($requestFromBob->id);

    // By notes: only Bob's row surfaces.
    $ids = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index', ['search' => 'client-demo']))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
    expect($ids)->toContain($requestFromBob->id);
    expect($ids)->not->toContain($requestFromAlice->id);

    // By requestable name: both rows surface (they target the
    // same asset).
    $ids = collect(
        $this->actingAsForApi($admin)
            ->getJson(route('api.requests.index', ['search' => 'SearchFixtureLaptop']))
            ->assertOk()
            ->json('rows')
    )->pluck('id')->all();
    expect($ids)->toContain($requestFromAlice->id);
    expect($ids)->toContain($requestFromBob->id);
});
