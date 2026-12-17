<?php

namespace Tests\Feature;

use App\Exceptions\CannotMakeFloaterException;
use App\Models\Company;
use App\Models\User;
use App\Services\UserCompanyAssignmentGuard;

test('null actor is always permitted (system context: cli, seeder, scheduler)', function () {
    expect(UserCompanyAssignmentGuard::reasonCannotAssign(null, []))->toBeNull();
    expect(UserCompanyAssignmentGuard::reasonCannotAssign(null, [1, 2]))->toBeNull();
});

test('non-empty resolved set is always permitted regardless of actor', function () {
    $actor = User::factory()->create();
    expect(UserCompanyAssignmentGuard::reasonCannotAssign($actor, [1]))->toBeNull();
    expect(UserCompanyAssignmentGuard::reasonCannotAssign($actor, [1, 2, 3]))->toBeNull();
});

test('superuser can assign empty set under any mode', function () {
    $super = User::factory()->superuser()->create();
    expect(UserCompanyAssignmentGuard::reasonCannotAssign($super, []))->toBeNull();

    $this->settings->enableMultipleFullCompanySupport();
    expect(UserCompanyAssignmentGuard::reasonCannotAssign($super, []))->toBeNull();

    $this->settings->enableFloaterMode();
    expect(UserCompanyAssignmentGuard::reasonCannotAssign($super, []))->toBeNull();
});

test('strict fmcs blocks companied non-super from assigning empty set', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $companyA = Company::factory()->create();
    $actor = User::factory()->forCompany($companyA->id)->create();

    expect(UserCompanyAssignmentGuard::reasonCannotAssign($actor, []))
        ->toBe('validation.fmcs_company');
});

test('floater mode blocks non-super without grant from assigning empty set', function () {
    $this->settings->enableFloaterMode();
    $companyA = Company::factory()->create();
    $actor = User::factory()->forCompany($companyA->id)->create();

    expect(UserCompanyAssignmentGuard::reasonCannotAssign($actor, []))
        ->toBe('admin/users/general.cannot_make_floater');
});

test('assertCanAssign throws CannotMakeFloaterException carrying the translation key', function () {
    $this->settings->enableFloaterMode();
    $companyA = Company::factory()->create();
    $actor = User::factory()->forCompany($companyA->id)->create();

    expect(fn () => UserCompanyAssignmentGuard::assertCanAssign($actor, []))
        ->toThrow(CannotMakeFloaterException::class);

    try {
        UserCompanyAssignmentGuard::assertCanAssign($actor, []);
    } catch (CannotMakeFloaterException $e) {
        expect($e->translationKey)->toBe('admin/users/general.cannot_make_floater');
    }
});

test('assertCanAssign does not throw when assignment is permitted', function () {
    $actor = User::factory()->superuser()->create();
    UserCompanyAssignmentGuard::assertCanAssign($actor, []);
    UserCompanyAssignmentGuard::assertCanAssign($actor, [1, 2]);
    expect(true)->toBeTrue();
});

// --------------------------------------------------------------------
// Model-level backstop: syncCompaniesWithLogging and
// syncCompaniesPreservingInvisibleTo must assert the guard themselves
// so a future write surface that forgets the pre-save check cannot
// silently empty the pivot. These tests prove the backstop fires on a
// DIRECT call, independent of any controller or tool.
// --------------------------------------------------------------------

test('syncCompaniesWithLogging throws when a non-super actor tries to empty the pivot under floater mode', function () {
    $this->settings->enableFloaterMode();
    [$companyA] = Company::factory()->count(1)->create();

    $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
    $target = User::factory()->forCompany($companyA->id)->create();

    $this->actingAs($actor);

    expect(fn () => $target->syncCompaniesWithLogging([]))
        ->toThrow(CannotMakeFloaterException::class);

    // Pivot must be untouched by the aborted sync.
    $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
});

test('syncCompaniesWithLogging throws when a non-super actor tries to empty the pivot under strict fmcs', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA] = Company::factory()->count(1)->create();

    $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
    $target = User::factory()->forCompany($companyA->id)->create();

    $this->actingAs($actor);

    expect(fn () => $target->syncCompaniesWithLogging([]))
        ->toThrow(CannotMakeFloaterException::class);

    $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
});

test('syncCompaniesPreservingInvisibleTo throws when the editor is a non-super companied user emptying the pivot under floater mode', function () {
    $this->settings->enableFloaterMode();
    [$companyA] = Company::factory()->count(1)->create();

    $editor = User::factory()->editUsers()->forCompany($companyA->id)->create();
    $target = User::factory()->forCompany($companyA->id)->create();

    $this->actingAs($editor);

    expect(fn () => $target->syncCompaniesPreservingInvisibleTo($editor, []))
        ->toThrow(CannotMakeFloaterException::class);

    $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
});

test('syncCompaniesWithLogging succeeds for superuser emptying pivot', function () {
    $this->settings->enableFloaterMode();
    [$companyA] = Company::factory()->count(1)->create();

    $target = User::factory()->forCompany($companyA->id)->create();
    $this->actingAs(User::factory()->superuser()->create());

    $target->syncCompaniesWithLogging([]);

    $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
});

test('syncCompaniesPreservingInvisibleTo preserves invisible memberships so empty submission does not trip the guard', function () {
    // Realistic FMCS scenario: target is in [A, B]. Editor only sees A.
    // Editor submits company_ids=[], which the preserving-sync folds
    // back to [B] because B is invisible to editor. Final set is [B]
    // (non-empty), so the guard doesn't fire and the target stays in B.
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $editor = User::factory()->editUsers()->forCompany($companyA->id)->create();
    $target = User::factory()->create();
    $target->companies()->syncWithoutDetaching([$companyA->id, $companyB->id]);

    $this->actingAs($editor);
    $target->syncCompaniesPreservingInvisibleTo($editor, []);

    $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
    $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyB->id]);
});
