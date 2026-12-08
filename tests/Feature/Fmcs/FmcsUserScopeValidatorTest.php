<?php

use App\Models\Company;
use App\Models\Department;
use App\Models\User;

/*
 * Regression coverage for GHSA-4jj6-58j6-qw5w. SaveUserRequest's manager_id
 * and department_id rules had exists:... but no FMCS scope check, so a
 * company-A editor could persist a victim's manager_id as a company-B
 * user or move the victim into a company-B department. Both outcomes
 * leaked cross-tenant data: foreign manager read access through the
 * Manager View feature on the first, department-roster PII on the second.
 */
test('editor cannot set cross company manager id', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->editUsers()->forCompany($companyA)->create();
    $victim = User::factory()->forCompany($companyA)->create();
    $foreignManager = User::factory()->forCompany($companyB)->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.users.update', $victim), [
            'first_name' => $victim->first_name,
            'last_name' => $victim->last_name,
            'username' => $victim->username,
            'company_ids' => [$companyA->id],
            'manager_id' => $foreignManager->id,
        ])
        ->assertStatusMessageIs('error');

    $victim->refresh();
    expect($victim->manager_id)->toBeNull('Cross-company manager_id must not persist.');
});

test('editor cannot set cross company department id', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->editUsers()->forCompany($companyA)->create();
    $victim = User::factory()->forCompany($companyA)->create();

    $foreignDepartment = Department::factory()->make();
    $foreignDepartment->company_id = $companyB->id;
    $foreignDepartment->setValidating(false);
    $foreignDepartment->save();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.users.update', $victim), [
            'first_name' => $victim->first_name,
            'last_name' => $victim->last_name,
            'username' => $victim->username,
            'company_ids' => [$companyA->id],
            'department_id' => $foreignDepartment->id,
        ])
        ->assertStatusMessageIs('error');

    $victim->refresh();
    expect($victim->department_id)->toBeNull('Cross-company department_id must not persist.');
});

test('editor can set same company manager id', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $company = Company::factory()->create();
    $actor = User::factory()->editUsers()->forCompany($company)->create();
    $victim = User::factory()->forCompany($company)->create();
    $sameCompanyManager = User::factory()->forCompany($company)->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.users.update', $victim), [
            'first_name' => $victim->first_name,
            'last_name' => $victim->last_name,
            'username' => $victim->username,
            'company_ids' => [$company->id],
            'manager_id' => $sameCompanyManager->id,
        ])
        ->assertStatusMessageIs('success');

    expect($victim->fresh()->manager_id)->toBe($sameCompanyManager->id);
});

test('editor can set same company department id', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $company = Company::factory()->create();
    $actor = User::factory()->editUsers()->forCompany($company)->create();
    $victim = User::factory()->forCompany($company)->create();

    $sameCompanyDepartment = Department::factory()->make();
    $sameCompanyDepartment->company_id = $company->id;
    $sameCompanyDepartment->setValidating(false);
    $sameCompanyDepartment->save();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.users.update', $victim), [
            'first_name' => $victim->first_name,
            'last_name' => $victim->last_name,
            'username' => $victim->username,
            'company_ids' => [$company->id],
            'department_id' => $sameCompanyDepartment->id,
        ])
        ->assertStatusMessageIs('success');

    expect($victim->fresh()->department_id)->toBe($sameCompanyDepartment->id);
});

test('superuser can set cross company manager id', function () {
    $this->settings->enableMultipleFullCompanySupport();

    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $actor = User::factory()->superuser()->create();
    $victim = User::factory()->forCompany($companyA)->create();
    $foreignManager = User::factory()->forCompany($companyB)->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.users.update', $victim), [
            'first_name' => $victim->first_name,
            'last_name' => $victim->last_name,
            'username' => $victim->username,
            'company_ids' => [$companyA->id],
            'manager_id' => $foreignManager->id,
        ])
        ->assertStatusMessageIs('success');

    expect($victim->fresh()->manager_id)->toBe($foreignManager->id);
});

test('fmcs off allows cross company manager id', function () {
    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $actor = User::factory()->editUsers()->forCompany($companyA)->create();
    $victim = User::factory()->forCompany($companyA)->create();
    $foreignManager = User::factory()->forCompany($companyB)->create();

    $this->actingAsForApi($actor)
        ->patchJson(route('api.users.update', $victim), [
            'first_name' => $victim->first_name,
            'last_name' => $victim->last_name,
            'username' => $victim->username,
            'manager_id' => $foreignManager->id,
        ])
        ->assertStatusMessageIs('success');

    expect($victim->fresh()->manager_id)->toBe($foreignManager->id);
});
