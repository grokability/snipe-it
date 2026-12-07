<?php

use App\Models\Asset;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\User;

/**
 * Coverage for the /hardware/requested bulk-cancel action. The
 * endpoint accepts ids[] from the queue-page checkbox selection and
 * cancels each open row the caller can see. Idempotent for rows
 * that are already canceled, missing requestables, or FMCS-scoped
 * out from under the caller.
 */
test('requires view assets permission', function () {
    $this->actingAs(User::factory()->create())
        ->post(route('requests.bulk-cancel'), ['ids' => [1]])
        ->assertForbidden();
});

test('empty selection flashes an error', function () {
    $this->actingAs(User::factory()->checkoutAssets()->create())
        ->post(route('requests.bulk-cancel'), ['ids' => []])
        ->assertRedirectToRoute('requests.index')
        ->assertSessionHas('error');
});

test('cancels every selected open request', function () {
    $admin = User::factory()->checkoutAssets()->create();
    $requests = CheckoutRequest::factory()->count(3)->create();

    $this->actingAs($admin)
        ->post(route('requests.bulk-cancel'), [
            'ids' => $requests->pluck('id')->all(),
        ])
        ->assertRedirectToRoute('requests.index')
        ->assertSessionHas('success');

    foreach ($requests as $request) {
        expect($request->fresh()->canceled_at)->not->toBeNull("Request {$request->id} should have been canceled.");
    }
});

test('already canceled rows are silently skipped', function () {
    // The action fires from a checkbox selection where any subset
    // can go stale between "load table" and "click Go". Rows that
    // are already canceled don't count toward the summary but
    // don't trigger an error either.
    $admin = User::factory()->checkoutAssets()->create();
    $canceled = CheckoutRequest::factory()->create(['canceled_at' => now()->subMinute()]);

    $this->actingAs($admin)
        ->post(route('requests.bulk-cancel'), [
            'ids' => [$canceled->id],
        ])
        ->assertRedirectToRoute('requests.index')
        ->assertSessionHas('warning');
});

test('fmcs prevents admin from canceling requests for other companies', function () {
    // Non-superuser admin in company A must not be able to bulk-
    // cancel a request against a company B asset even if they
    // craft the id into the payload directly. Superuser bypass
    // is exercised in test_superuser_can_cancel_across_companies.
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $adminInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
    $assetInB = Asset::factory()->for($companyB)->requestable()->create();
    $requestInB = CheckoutRequest::factory()->create([
        'requestable_id' => $assetInB->id,
        'requestable_type' => Asset::class,
    ]);

    $this->actingAs($adminInA)
        ->post(route('requests.bulk-cancel'), [
            'ids' => [$requestInB->id],
        ])
        ->assertRedirectToRoute('requests.index');

    expect($requestInB->fresh()->canceled_at)->toBeNull('Cross-company request must not be canceled by an admin who cannot see it.');
});

test('fmcs prevents bulk cancel of assetmodel parent requests filed by other tenants', function () {
    // Regression for CAND-15 (Wojciech Ciemski). AssetModel has no
    // company_id, so Company::isCurrentUserHasAccess on the
    // requestable short-circuits to true for every actor. A
    // non-superuser in Company A could bulk-cancel a Company B
    // user's pending AssetModel-parent request. Fix adds a second
    // isCurrentUserHasAccess check on the requesting user, which
    // routes through User's CompanyableScope.
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $adminInA = $companyA->users()->save(User::factory()->checkoutAssets()->make());
    $requesterInB = $companyB->users()->save(User::factory()->make());

    $sharedModel = \App\Models\AssetModel::factory()->create();

    $foreignRequest = CheckoutRequest::factory()->create([
        'user_id' => $requesterInB->id,
        'requestable_id' => $sharedModel->id,
        'requestable_type' => \App\Models\AssetModel::class,
    ]);

    $this->actingAs($adminInA)
        ->post(route('requests.bulk-cancel'), [
            'ids' => [$foreignRequest->id],
        ])
        ->assertRedirectToRoute('requests.index');

    expect($foreignRequest->fresh()->canceled_at)->toBeNull('Cross-tenant AssetModel-parent request must not be canceled by Company A admin.');
});

test('superuser can cancel across companies', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $superuser = User::factory()->superuser()->create();
    $assetInA = Asset::factory()->for($companyA)->requestable()->create();
    $assetInB = Asset::factory()->for($companyB)->requestable()->create();

    $requestA = CheckoutRequest::factory()->create([
        'requestable_id' => $assetInA->id,
        'requestable_type' => Asset::class,
    ]);
    $requestB = CheckoutRequest::factory()->create([
        'requestable_id' => $assetInB->id,
        'requestable_type' => Asset::class,
    ]);

    $this->actingAs($superuser)
        ->post(route('requests.bulk-cancel'), [
            'ids' => [$requestA->id, $requestB->id],
        ])
        ->assertRedirectToRoute('requests.index')
        ->assertSessionHas('success');

    expect($requestA->fresh()->canceled_at)->not->toBeNull();
    expect($requestB->fresh()->canceled_at)->not->toBeNull();
});
