<?php

use App\Models\Company;
use App\Models\User;

test('multi company admin cannot assign cross company manager in strict mode', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$companyA->id, $companyB->id]);
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$companyB->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$companyA->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeFalse('Target-compat must block a cross-company manager even when the actor can see both tenants.');
    expect($target->getErrors()->toArray())->toHaveKey('manager_id');
});

test('same company manager assignment passes in strict mode', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $company = Company::factory()->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$company->id]);
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$company->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$company->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('Same-company manager must pass target-compat.');
});

test('pivot overlap allows manager assignment in strict mode', function () {
    // User pivot: manager in A+B, target in B+C. The
    // overlap on B is enough to satisfy the invariant.
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB, $companyC] = Company::factory()->count(3)->create();

    $actor = User::factory()->superuser()->create();
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$companyB->id, $companyC->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$companyA->id, $companyB->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('A manager whose pivot overlaps the target on at least one company must be allowed.');
});

test('child company manager allowed for parent company target', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $parent = Company::factory()->create();
    $child = Company::factory()->create(['parent_id' => $parent->id]);

    $actor = User::factory()->create();
    $actor->companies()->sync([$parent->id, $child->id]);
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$parent->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$child->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('A child-company manager must be allowed for a parent-company target under the hierarchy expansion.');
});

test('null company manager allowed on companied target when floater is on', function () {
    $this->settings->enableFloaterMode();
    $company = Company::factory()->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$company->id]);
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$company->id]);

    // withoutCompany() suppresses the default UserFactory pivot
    // attach so the manager is genuinely pivot-less, which is the
    // "null-company user" the floater branch is supposed to cover.
    $manager = User::factory()->withoutCompany()->create();

    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('A null-company manager must be allowed against a companied target when floater mode is on.');
});

test('null company target accepts companied manager when floater is on', function () {
    $this->settings->enableFloaterMode();
    $company = Company::factory()->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$company->id]);
    $this->actingAs($actor);

    $target = User::factory()->withoutCompany()->create();
    $manager = User::factory()->create();
    $manager->companies()->sync([$company->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('A null-company target must accept a companied manager when floater mode is on.');
});

test('null company manager blocked when floater is off', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $this->settings->disableFloaterMode();
    $company = Company::factory()->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$company->id]);
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$company->id]);
    $manager = User::factory()->withoutCompany()->create();

    $target->manager_id = $manager->id;

    expect($target->save())->toBeFalse('Strict mode must reject a null-company manager against a companied target.');
    expect($target->getErrors()->toArray())->toHaveKey('manager_id');
});

test('cross company manager rejected under scoped locations mode', function () {
    // Location-scoping doesn't touch manager assignment directly,
    // but the rule must still enforce cross-company rejection when
    // the deployment also has scope_locations_fmcs on.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$companyA->id, $companyB->id]);
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$companyB->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$companyA->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeFalse('Cross-company manager must stay rejected when scoped locations mode is also on.');
});

test('cli save without auth bypasses target compat', function () {
    // Matches the sibling fmcs_* rules: LDAP sync, importer,
    // seeders, queue workers have no FMCS scope to measure against
    // and the CLI trust boundary authorizes those writes.
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $target = User::factory()->create();
    $target->companies()->sync([$companyB->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$companyA->id]);

    // No actingAs call. auth()->check() is false.
    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('CLI (no-auth) save must bypass target-compat so LDAP sync and importers stay functional.');
});

test('superuser bypasses target compat', function () {
    // House convention for validator-level FMCS rules: superusers
    // pass. Matches the fmcs_manager / fmcs_department / fmcs_location
    // bypass branches and the existing superuser test in
    // FmcsModelRuleCoverageTest.
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();

    $actor = User::factory()->superuser()->create();
    $this->actingAs($actor);

    $target = User::factory()->create();
    $target->companies()->sync([$companyB->id]);
    $manager = User::factory()->create();
    $manager->companies()->sync([$companyA->id]);

    $target->manager_id = $manager->id;

    expect($target->save())->toBeTrue('Superuser must not be blocked by the target-compat rule.');
});

test('null manager id write passes target compat', function () {
    // Clearing a manager is a legitimate workflow (user departs,
    // reorg). The rule early-returns true on empty values.
    $this->settings->enableMultipleFullCompanySupport();
    $company = Company::factory()->create();

    $actor = User::factory()->create();
    $actor->companies()->sync([$company->id]);
    $this->actingAs($actor);

    $manager = User::factory()->create();
    $manager->companies()->sync([$company->id]);
    $target = User::factory()->create(['manager_id' => $manager->id]);
    $target->companies()->sync([$company->id]);

    $target->manager_id = null;

    expect($target->save())->toBeTrue('Null manager_id writes must pass target-compat.');
});
