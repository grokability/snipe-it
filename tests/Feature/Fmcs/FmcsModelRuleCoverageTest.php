<?php

use App\Models\Company;
use App\Models\Department;
use App\Models\Location;
use App\Models\User;

/**
 * Model-level FMCS rule coverage for GHSA-w4qp-gxf4-jhgg.
 */
test('user save rejects cross company manager id', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->forCompany($companyA)->create();
    $target = User::factory()->forCompany($companyA)->create();
    $crossManager = User::factory()->forCompany($companyB)->create();

    $this->actingAs($actor);

    $target->manager_id = $crossManager->id;

    expect($target->save())->toBeFalse('User save should reject a cross-company manager_id via the fmcs_manager rule on $rules.');
    expect($target->getErrors()->toArray())->toHaveKey('manager_id');
});

test('user save rejects cross company department id', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->forCompany($companyA)->create();
    $target = User::factory()->forCompany($companyA)->create();
    $crossDepartment = Department::factory()->create(['company_id' => $companyB->id]);

    $this->actingAs($actor);

    $target->department_id = $crossDepartment->id;

    expect($target->save())->toBeFalse('User save should reject a cross-company department_id via the fmcs_department rule on $rules.');
    expect($target->getErrors()->toArray())->toHaveKey('department_id');
});

test('user save rejects cross company location id under scoped locations', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->forCompany($companyA)->create();
    $target = User::factory()->forCompany($companyA)->create();
    $crossLocation = Location::factory()->create(['company_id' => $companyB->id]);

    $this->actingAs($actor);

    $target->location_id = $crossLocation->id;

    expect($target->save())->toBeFalse('User save should reject a cross-company location_id via the fmcs_location rule on $rules.');
    expect($target->getErrors()->toArray())->toHaveKey('location_id');
});

test('user save allows same company manager department location', function () {
    // Positive regression: the rules must not over-reject legitimate writes.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $company = Company::factory()->create();

    $actor = User::factory()->forCompany($company)->create();
    $target = User::factory()->forCompany($company)->create();
    $manager = User::factory()->forCompany($company)->create();
    $department = Department::factory()->create(['company_id' => $company->id]);
    $location = Location::factory()->create(['company_id' => $company->id]);

    $this->actingAs($actor);

    $target->manager_id = $manager->id;
    $target->department_id = $department->id;
    $target->location_id = $location->id;

    expect($target->save())->toBeTrue('User save should accept same-company references.');
});

test('location save rejects cross company manager id', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->forCompany($companyA)->create();
    $location = Location::factory()->create(['company_id' => $companyA->id]);
    $crossManager = User::factory()->forCompany($companyB)->create();

    $this->actingAs($actor);

    $location->manager_id = $crossManager->id;

    expect($location->save())->toBeFalse('Location save should reject a cross-company manager_id via the fmcs_manager rule on $rules.');
    expect($location->getErrors()->toArray())->toHaveKey('manager_id');
});

test('department save rejects cross company manager id', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->forCompany($companyA)->create();
    $department = Department::factory()->create(['company_id' => $companyA->id]);
    $crossManager = User::factory()->forCompany($companyB)->create();

    $this->actingAs($actor);

    $department->manager_id = $crossManager->id;

    expect($department->save())->toBeFalse('Department save should reject a cross-company manager_id via the fmcs_manager rule on $rules.');
    expect($department->getErrors()->toArray())->toHaveKey('manager_id');
});

test('department save rejects cross company location id under scoped locations', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->forCompany($companyA)->create();
    $department = Department::factory()->create(['company_id' => $companyA->id]);
    $crossLocation = Location::factory()->create(['company_id' => $companyB->id]);

    $this->actingAs($actor);

    $department->location_id = $crossLocation->id;

    expect($department->save())->toBeFalse('Department save should reject a cross-company location_id via the fmcs_location rule on $rules.');
    expect($department->getErrors()->toArray())->toHaveKey('location_id');
});

test('superuser bypasses all three rules', function () {
    // Superusers have full FMCS scope, so isCurrentUserHasAccess always
    // returns true for them. Rules must not inadvertently block them.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $superuser = User::factory()->superuser()->create();
    $target = User::factory()->forCompany($companyA)->create();
    $manager = User::factory()->forCompany($companyB)->create();
    $department = Department::factory()->create(['company_id' => $companyB->id]);
    $location = Location::factory()->create(['company_id' => $companyB->id]);

    $this->actingAs($superuser);

    $target->manager_id = $manager->id;
    $target->department_id = $department->id;
    $target->location_id = $location->id;

    expect($target->save())->toBeTrue('Superuser must not be blocked by the actor-scope fmcs_* rules.');
});

test('cli save without auth allows cross company references', function () {
    // CLI (LDAP sync, importer, seeders, queue workers) runs with no
    // authenticated actor, so there is no FMCS scope to compare
    // against. The CLI trust boundary authorizes those paths. Rules
    // must early-return true when auth()->check() is false, matching
    // the comment Notes on each validator.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $target = User::factory()->forCompany($companyA)->create();
    $manager = User::factory()->forCompany($companyB)->create();
    $department = Department::factory()->create(['company_id' => $companyB->id]);
    $location = Location::factory()->create(['company_id' => $companyB->id]);

    // No actingAs call. auth()->check() is false.
    $target->manager_id = $manager->id;
    $target->department_id = $department->id;
    $target->location_id = $location->id;

    expect($target->save())->toBeTrue('CLI (no-auth) save should pass fmcs_* rules so LDAP sync and importers stay functional.');
});

test('null values pass all three rules', function () {
    // Clearing manager / department / location is a legitimate
    // workflow (user departs, department shuts down). The validators
    // early-return true on empty values so null writes always pass.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    $company = Company::factory()->create();

    $actor = User::factory()->forCompany($company)->create();
    $target = User::factory()->forCompany($company)->create(['manager_id' => null, 'department_id' => null, 'location_id' => null]);

    $this->actingAs($actor);

    $target->manager_id = null;
    $target->department_id = null;
    $target->location_id = null;

    expect($target->save())->toBeTrue('Null writes should pass the fmcs_* rules.');
});
