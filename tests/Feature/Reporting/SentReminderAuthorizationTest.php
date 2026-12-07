<?php

use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
use App\Models\User;
use App\Notifications\UnacceptedAssetReminderNotification;
use Illuminate\Support\Facades\Notification;

/**
 * Auth + FMCS pins for the per-row reminder-send endpoint on the moved
 * /unaccepted-acceptances surface. Gate shifted from reports.view to
 * canCheckoutAtLeastOneItemType in v8.9 so the mutating path isn't
 * reachable by a read-only Reports grant.
 */
test('user without checkout grant cannot send reminder', function () {
    Notification::fake();

    $assignee = User::factory()->create(['email' => 'assignee@example.test']);
    $asset = Asset::factory()->create();
    $acceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($asset, 'checkoutable')
        ->for($assignee, 'assignedTo')
        ->create();

    $this->actingAs(User::factory()->create())
        ->post(route('unaccepted-acceptances.send-reminder'), ['acceptance_id' => $acceptance->id])
        ->assertForbidden();

    Notification::assertNothingSent();
});

test('user with reports view only cannot send reminder', function () {
    // Regression pin for the v8.9 move. reports.view alone no
    // longer unlocks a reminder send. The actor must hold a
    // checkout grant on at least one type.
    Notification::fake();

    $assignee = User::factory()->create(['email' => 'assignee@example.test']);
    $asset = Asset::factory()->create();
    $acceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($asset, 'checkoutable')
        ->for($assignee, 'assignedTo')
        ->create();

    $this->actingAs(User::factory()->canViewReports()->create())
        ->post(route('unaccepted-acceptances.send-reminder'), ['acceptance_id' => $acceptance->id])
        ->assertForbidden();

    Notification::assertNothingSent();
});

test('checkout user can send reminder for their own company', function () {
    Notification::fake();
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA] = Company::factory()->count(2)->create();

    $assignee = User::factory()->forCompany($companyA)->create(['email' => 'assignee@example.test']);
    $asset = Asset::factory()->create(['company_id' => $companyA->id]);
    $reporter = User::factory()->checkoutAccessories()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($asset, 'checkoutable')
        ->for($assignee, 'assignedTo')
        ->create();

    $this->actingAs($reporter)
        ->post(route('unaccepted-acceptances.send-reminder'), ['acceptance_id' => $acceptance->id])
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('success');

    Notification::assertSentTo($assignee, UnacceptedAssetReminderNotification::class);
});

test('checkout user cannot send reminder for another company', function () {
    Notification::fake();
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assignee = User::factory()->create(['email' => 'assignee@example.test']);
    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $reporter = User::factory()->checkoutAccessories()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($assetB, 'checkoutable')
        ->for($assignee, 'assignedTo')
        ->create();

    $this->actingAs($reporter)
        ->post(route('unaccepted-acceptances.send-reminder'), ['acceptance_id' => $acceptance->id])
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('error');

    Notification::assertNothingSent();
});

test('pivot only user cannot send reminder for another company', function () {
    Notification::fake();
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assignee = User::factory()->create(['email' => 'assignee@example.test']);
    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $reporter = User::factory()->checkoutAccessories()->withoutCompany()->create();
    $reporter->companies()->sync([$companyA->id]);

    $acceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($assetB, 'checkoutable')
        ->for($assignee, 'assignedTo')
        ->create();

    $this->actingAs($reporter)
        ->post(route('unaccepted-acceptances.send-reminder'), ['acceptance_id' => $acceptance->id])
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('error');

    Notification::assertNothingSent();
});

test('superuser can send reminder for any company', function () {
    Notification::fake();
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $assignee = User::factory()->create(['email' => 'assignee@example.test']);
    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);
    $superuser = User::factory()->superuser()->forCompany($companyA)->create();
    $acceptance = CheckoutAcceptance::factory()
        ->pending()
        ->for($assetB, 'checkoutable')
        ->for($assignee, 'assignedTo')
        ->create();

    $this->actingAs($superuser)
        ->post(route('unaccepted-acceptances.send-reminder'), ['acceptance_id' => $acceptance->id])
        ->assertRedirectToRoute('unaccepted-acceptances.index')
        ->assertSessionHas('success');

    Notification::assertSentTo($assignee, UnacceptedAssetReminderNotification::class);
});
