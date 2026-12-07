<?php

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
use App\Models\User;

/**
 * Auth + FMCS pins for the acceptance-delete endpoint on the moved
 * /unaccepted-acceptances surface. Gate shifted from reports.view to
 * canCheckoutAtLeastOneItemType in v8.9 so the mutating path isn't
 * reachable by a read-only Reports grant.
 */
test('user without checkout grant cannot delete acceptance', function () {
    $acceptance = CheckoutAcceptance::factory()->pending()->create();

    $this->actingAs(User::factory()->create())
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertForbidden();

    expect($acceptance->fresh()->deleted_at)->toBeNull();
});

test('user with reports view only cannot delete acceptance', function () {
    // reports.view no longer unlocks the acceptance mutations.
    $acceptance = CheckoutAcceptance::factory()->pending()->create();

    $this->actingAs(User::factory()->canViewReports()->create())
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertForbidden();

    expect($acceptance->fresh()->deleted_at)->toBeNull();
});

test('checkout user can delete acceptance for their own company', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA] = Company::factory()->count(2)->create();

    $asset = Asset::factory()->create(['company_id' => $companyA->id]);
    $reporter = User::factory()->checkoutAccessories()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()->pending()->for($asset, 'checkoutable')->create();

    $this->actingAs($reporter)
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('success');

    expect($acceptance->fresh()->deleted_at)->not->toBeNull();
});

test('checkout user cannot delete acceptance belonging to another company', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $reporter = User::factory()->checkoutAccessories()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()->pending()->for($assetB, 'checkoutable')->create();

    $this->actingAs($reporter)
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('error');

    expect($acceptance->fresh()->deleted_at)->toBeNull();
});

test('superuser can delete acceptance from any company', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $superuser = User::factory()->superuser()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()->pending()->for($assetB, 'checkoutable')->create();

    $this->actingAs($superuser)
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('success');

    expect($acceptance->fresh()->deleted_at)->not->toBeNull();
});

test('pivot only user cannot delete acceptance belonging to another company', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $reporter = User::factory()->checkoutAccessories()->withoutCompany()->create();
    $reporter->companies()->sync([$companyA->id]);

    $acceptance = CheckoutAcceptance::factory()->pending()->for($assetB, 'checkoutable')->create();

    $this->actingAs($reporter)
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('error');

    expect($acceptance->fresh()->deleted_at)->toBeNull();
});

test('company scoping not enforced when fmcs disabled', function () {
    $this->settings->disableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $reporter = User::factory()->checkoutAccessories()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()->pending()->for($assetB, 'checkoutable')->create();

    $this->actingAs($reporter)
        ->delete(route('unaccepted-acceptances.destroy', $acceptance->id))
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('success');

    expect($acceptance->fresh()->deleted_at)->not->toBeNull();
});
