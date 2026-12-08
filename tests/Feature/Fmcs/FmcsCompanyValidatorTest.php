<?php

use App\Models\Company;
use App\Models\User;
use Illuminate\Support\Facades\Validator;

/**
 * Regression coverage for GitHub issue #19192, part 1 of 4.
 *
 * Exercises the fmcs_company validator in isolation across the settings
 * and actor context matrix. Per Snipe's FMCS adversarial-tests memory,
 * cover strict and floater and non-FMCS with superuser and non-superuser
 * actors, plus the CLI (no-auth) posture and the pseudo-company carve-out
 * for uncompanied actors in strict mode.
 *
 * The rule is exercised on its own (not against each model's full $rules)
 * so unrelated pseudo-rules like License::limit_change don't crash the
 * runner. A companion sanity file, FmcsCompanyRuleWiringTest, asserts
 * every affected model's $rules array carries the rule.
 */
test('rule rejects null in strict fmcs for non superuser', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    auth()->login(User::factory()->create());

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeTrue();
    expect($validator->errors()->toArray())->toHaveKey('company_id');
});

test('rule accepts null in strict fmcs for superuser', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    auth()->login(User::factory()->superuser()->create());

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeFalse();
});

test('rule accepts null when floater mode enabled', function () {
    $this->settings->enableFloaterMode();
    auth()->login(User::factory()->create());

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeFalse();
});

test('rule accepts null when fmcs off', function () {
    $this->settings->disableMultipleFullCompanySupport();
    auth()->login(User::factory()->create());

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeFalse();
});

test('rule accepts non null in strict fmcs for non superuser', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    auth()->login(User::factory()->create());
    $company = Company::factory()->create();

    $validator = Validator::make(['company_id' => $company->id], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeFalse();
});

test('rule accepts null when no auth context', function () {
    // CLI, seeders, and importers deliberately bypass, matching the
    // SaveUserRequest cannot_make_floater gate's posture.
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    auth()->logout();

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeFalse();
});

test('rule accepts null for uncompanied non superuser in strict mode', function () {
    // Regression guard for the pseudo-company workflow. Under
    // Company::scopeCompanyablesDirectly in strict mode, actors
    // with no company memberships are scoped to null-company rows
    // (whereNull($column)). Null IS a valid company id for them.
    // Forcing them to pick a non-null company would both lock them
    // out of their normal workflow AND produce a row they wouldn't
    // be able to see afterward.
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $actor = User::factory()->withoutCompany()->create();
    expect($actor->companies()->exists())->toBeFalse('test precondition: actor is uncompanied');
    auth()->login($actor);

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeFalse();
});

test('rule still rejects null for companied non superuser in strict mode', function () {
    // Reporter's #19192 case. A non-superuser WITH company
    // memberships submitting a null company_id would land an
    // invisible row. That must still fail.
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();

    $company = Company::factory()->create();
    $actor = $company->users()->save(User::factory()->create());
    expect($actor->companies()->exists())->toBeTrue('test precondition: actor has memberships');
    auth()->login($actor);

    $validator = Validator::make(['company_id' => null], ['company_id' => 'fmcs_company']);

    expect($validator->fails())->toBeTrue();
});
