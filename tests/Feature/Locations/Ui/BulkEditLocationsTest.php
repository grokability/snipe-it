<?php

use App\Models\Company;
use App\Models\Location;
use App\Models\User;

test('permission required to render bulk edit form', function () {
    $locations = Location::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('locations.bulkdelete.show'), [
            'bulk_actions' => 'edit',
            'ids' => $locations->pluck('id')->all(),
        ])
        ->assertForbidden();
});

test('renders bulk edit form when edit action is selected', function () {
    $locations = Location::factory()->count(2)->create();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkdelete.show'), [
            'bulk_actions' => 'edit',
            'ids' => $locations->pluck('id')->all(),
        ])
        ->assertOk()
        ->assertSee($locations->first()->name)
        ->assertSee($locations->last()->name)
        ->assertSee(route('locations.bulkedit.store'), false);
});

test('redirects to index when no ids submitted to bulk edit', function () {
    $this->actingAs(User::factory()->superuser()->create())
        ->from(route('locations.index'))
        ->post(route('locations.bulkdelete.show'), [
            'bulk_actions' => 'edit',
            'ids' => [],
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('error');
});

test('permission required to save bulk edit', function () {
    $locations = Location::factory()->count(2)->create();

    $this->actingAs(User::factory()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => $locations->pluck('id')->all(),
            'currency' => 'EUR',
        ])
        ->assertForbidden();
});

test('applies parent id to every selected location', function () {
    $newParent = Location::factory()->create();
    $targets = Location::factory()->count(3)->create();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => $targets->pluck('id')->all(),
            'parent_id' => $newParent->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    foreach ($targets as $target) {
        expect($target->fresh()->parent_id)->toBe($newParent->id);
    }
});

test('skips parent id on the row that would become its own parent', function () {
    // If the operator picks a location that is itself in the selection
    // as the new parent, that specific row must skip parent_id but
    // other rows in the selection still get moved under it. Other
    // fields on the self-picked row still apply.
    $selfPicked = Location::factory()->create();
    $sibling = Location::factory()->create();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$selfPicked->id, $sibling->id],
            'parent_id' => $selfPicked->id,
            'currency' => 'JPY',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($selfPicked->fresh()->parent_id)->toBeNull();
    expect($selfPicked->fresh()->currency)->toBe('JPY');
    expect($sibling->fresh()->parent_id)->toBe($selfPicked->id);
    expect($sibling->fresh()->currency)->toBe('JPY');
});

test('applies manager id and currency and state and country', function () {
    $manager = User::factory()->create();
    $targets = Location::factory()->count(2)->create();

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => $targets->pluck('id')->all(),
            'manager_id' => $manager->id,
            'currency' => 'CAD',
            'state' => 'ON',
            'country' => 'CA',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    foreach ($targets as $target) {
        $fresh = $target->fresh();
        expect($fresh->manager_id)->toBe($manager->id);
        expect($fresh->currency)->toBe('CAD');
        expect($fresh->state)->toBe('ON');
        expect($fresh->country)->toBe('CA');
    }
});

test('null state checkbox clears the state column', function () {
    $target = Location::factory()->create(['state' => 'CA']);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'null_state' => '1',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($target->fresh()->state)->toBeNull();
});

test('company id is applied only when fmcs is on', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $company = Company::factory()->create();
    $target = Location::factory()->create(['company_id' => null]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'company_id' => $company->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($target->fresh()->company_id)->toBe($company->id);
});

test('company id is ignored when fmcs is off', function () {
    $this->settings->disableMultipleFullCompanySupport();
    $company = Company::factory()->create();
    $target = Location::factory()->create(['company_id' => null]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'company_id' => $company->id,
            'currency' => 'USD',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    $fresh = $target->fresh();
    expect($fresh->company_id)->toBeNull();
    expect($fresh->currency)->toBe('USD');
});

test('blank fields are skipped so other columns survive', function () {
    // Operator only wants to change the currency. Every other field
    // on the row must survive the bulk write untouched.
    $existingManager = User::factory()->create();
    $target = Location::factory()->create([
        'currency' => 'USD',
        'country' => 'US',
        'manager_id' => $existingManager->id,
    ]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'currency' => 'GBP',
            'country' => '',
            'manager_id' => '',
            'parent_id' => '',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    $fresh = $target->fresh();
    expect($fresh->currency)->toBe('GBP');
    expect($fresh->country)->toBe('US');
    expect($fresh->manager_id)->toBe($existingManager->id);
});

test('all blank fields returns warning and updates nothing', function () {
    $target = Location::factory()->create(['currency' => 'USD']);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'currency' => '',
            'country' => '',
            'manager_id' => '',
            'parent_id' => '',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('warning');

    expect($target->fresh()->currency)->toBe('USD');
});

test('non superuser cannot bulk reassign company even within their own memberships', function () {
    // Bulk company reassignment is superuser-only under FMCS. A
    // company-scoped user with multi-membership can still reassign
    // via the single-location edit path, but bulk has amplified
    // blast radius and the more defensive default applies here.
    $this->settings->enableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $editor = User::factory()->editLocations()->forCompany($companyA)->create();
    $editor->companies()->sync([$companyA->id, $companyB->id]);

    $target = Location::factory()->create(['company_id' => $companyA->id]);

    $this->actingAs($editor)
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'company_id' => $companyB->id,
            'currency' => 'EUR',
        ])
        ->assertRedirect(route('locations.index'));

    $fresh = $target->fresh();
    expect($fresh->company_id)->toBe($companyA->id, 'Non-superuser cannot bulk-reassign company_id, even to a company they belong to.');
    expect($fresh->currency)->toBe('EUR', 'Other fields still apply after the company_id is filtered out.');
});

test('non superuser cannot null company in bulk when fmcs is on', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();

    $editor = User::factory()->editLocations()->forCompany($companyA)->create();
    $editor->companies()->sync([$companyA->id]);

    $target = Location::factory()->create(['company_id' => $companyA->id]);

    $this->actingAs($editor)
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'null_company_id' => '1',
            'currency' => 'EUR',
        ])
        ->assertRedirect(route('locations.index'));

    $fresh = $target->fresh();
    expect($fresh->company_id)->toBe($companyA->id, 'Non-superuser null_company_id checkbox must be a no-op.');
    expect($fresh->currency)->toBe('EUR');
});

test('superuser can reassign company in bulk when fmcs is on', function () {
    $this->settings->enableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $target = Location::factory()->create(['company_id' => $companyA->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'company_id' => $companyB->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($target->fresh()->company_id)->toBe($companyB->id);
});

test('scope locations fmcs skips company id on rows with cross company users', function () {
    // Under FMCS + location scoping, reassigning a location's
    // company to a company that doesn't match items or users at
    // that location would create visibility mismatches. The bulk
    // path skips company_id per row instead of failing the whole
    // batch, so other fields on that row still apply and a warning
    // flash tells the operator how many rows were skipped.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $clean = Location::factory()->create(['company_id' => $companyA->id]);

    // conflicted: has a user pinned at that location whose company
    // pivot is Company A. Moving the location to Company B would
    // leave the user stranded at a location whose tenant they
    // can't receive from under strict FMCS.
    $conflicted = Location::factory()->create(['company_id' => $companyA->id]);
    $userAtConflicted = User::factory()->forCompany($companyA)->create(['location_id' => $conflicted->id]);
    $userAtConflicted->companies()->sync([$companyA->id]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$clean->id, $conflicted->id],
            'company_id' => $companyB->id,
            'currency' => 'JPY',
        ])
        ->assertRedirect(route('locations.index'));

    expect($clean->fresh()->company_id)->toBe($companyB->id);
    expect($clean->fresh()->currency)->toBe('JPY');
    expect($conflicted->fresh()->company_id)->toBe($companyA->id);
    expect($conflicted->fresh()->currency)->toBe('JPY');

    $response->assertSessionHas('success');
    $response->assertSessionHas('warning');
});

test('parent id is skipped when new parent belongs to a different company', function () {
    // FMCS on. Location A is in Company X; picking a Company Y
    // parent would violate the child.company == parent.company
    // invariant that single-edit enforces. Bulk skips parent_id
    // for that row and applies other fields normally.
    $this->settings->enableMultipleFullCompanySupport();

    $companyX = Company::factory()->create();
    $companyY = Company::factory()->create();

    $mismatchedParent = Location::factory()->create(['company_id' => $companyY->id]);
    $target = Location::factory()->create(['company_id' => $companyX->id, 'parent_id' => null]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'parent_id' => $mismatchedParent->id,
            'currency' => 'USD',
        ])
        ->assertRedirect(route('locations.index'));

    $fresh = $target->fresh();
    expect($fresh->parent_id)->toBeNull('parent_id must be skipped when it would leave the child in a different company than its parent.');
    expect($fresh->currency)->toBe('USD', 'Other fields still apply.');

    $response->assertSessionHas('warning');
});

test('company id is skipped when existing parent would be in different company', function () {
    // FMCS on. Location has an existing parent in Company X.
    // Operator changes company_id to Company Y but leaves parent_id
    // untouched. That would violate the invariant, so company_id
    // is the skip (respect the existing hierarchy).
    $this->settings->enableMultipleFullCompanySupport();

    $companyX = Company::factory()->create();
    $companyY = Company::factory()->create();

    $existingParent = Location::factory()->create(['company_id' => $companyX->id]);
    $target = Location::factory()->create(['company_id' => $companyX->id, 'parent_id' => $existingParent->id]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'company_id' => $companyY->id,
            'currency' => 'USD',
        ])
        ->assertRedirect(route('locations.index'));

    $fresh = $target->fresh();
    expect($fresh->company_id)->toBe($companyX->id, 'company_id must be skipped when the existing parent is in a different company.');
    expect($fresh->parent_id)->toBe($existingParent->id);
    expect($fresh->currency)->toBe('USD');

    $response->assertSessionHas('warning');
});

test('parent and company together are allowed when they match', function () {
    // FMCS on. Operator submits both parent_id and company_id and
    // they line up. No mismatch, no skip.
    $this->settings->enableMultipleFullCompanySupport();

    $companyY = Company::factory()->create();
    $newParent = Location::factory()->create(['company_id' => $companyY->id]);
    $target = Location::factory()->create(['company_id' => Company::factory()->create()->id, 'parent_id' => null]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'parent_id' => $newParent->id,
            'company_id' => $companyY->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success')
        ->assertSessionMissing('warning');

    $fresh = $target->fresh();
    expect($fresh->company_id)->toBe($companyY->id);
    expect($fresh->parent_id)->toBe($newParent->id);
});

test('scope locations fmcs reports all skipped when every row has cross company users', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $target = Location::factory()->create(['company_id' => $companyA->id]);
    $user = User::factory()->forCompany($companyA)->create(['location_id' => $target->id]);
    $user->companies()->sync([$companyA->id]);

    // Only company_id was requested. Every row's company_id gets
    // skipped, so no updates apply anywhere and the operator sees
    // the "no locations were reassigned" warning instead of the
    // generic "no fields changed" one.
    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'company_id' => $companyB->id,
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('warning')
        ->assertSessionMissing('success');

    expect($target->fresh()->company_id)->toBe($companyA->id);
});

test('scoped editor cannot bulk edit a location outside their scope', function () {
    // With scope_locations_fmcs on, the CompanyableScope hides
    // out-of-tenant locations from Location::whereIn(), so a POST
    // that names one silently drops it from the update batch.
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $editor = User::factory()->editLocations()->forCompany($companyA)->create();
    $editor->companies()->sync([$companyA->id]);

    $ownLocation = Location::factory()->create(['company_id' => $companyA->id, 'currency' => 'USD']);
    $otherTenantLocation = Location::factory()->create(['company_id' => $companyB->id, 'currency' => 'USD']);

    $this->actingAs($editor)
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$ownLocation->id, $otherTenantLocation->id],
            'currency' => 'JPY',
        ])
        ->assertRedirect(route('locations.index'));

    expect($ownLocation->fresh()->currency)->toBe('JPY');
    expect($otherTenantLocation->fresh()->currency)->toBe('USD', 'Location outside editor scope must not be touched.');
});

test('null parent id checkbox clears the parent column', function () {
    $existingParent = Location::factory()->create();
    $target = Location::factory()->create(['parent_id' => $existingParent->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'null_parent_id' => '1',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($target->fresh()->parent_id)->toBeNull();
});

test('null manager id checkbox clears the manager column', function () {
    $existingManager = User::factory()->create();
    $target = Location::factory()->create(['manager_id' => $existingManager->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'null_manager_id' => '1',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($target->fresh()->manager_id)->toBeNull();
});

test('null currency and null country checkboxes clear those columns', function () {
    $target = Location::factory()->create(['currency' => 'USD', 'country' => 'US']);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'null_currency' => '1',
            'null_country' => '1',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    $fresh = $target->fresh();
    expect($fresh->currency)->toBeNull();
    expect($fresh->country)->toBeNull();
});

test('null checkbox wins over a populated field value', function () {
    // Operator picked a manager AND also checked the null_manager_id
    // box. Clear intent wins over the picked value so the row ends
    // up null. Matches the users bulk-edit precedence.
    $picked = User::factory()->create();
    $existing = User::factory()->create();
    $target = Location::factory()->create(['manager_id' => $existing->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'manager_id' => $picked->id,
            'null_manager_id' => '1',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    expect($target->fresh()->manager_id)->toBeNull();
});

test('null company id is ignored when fmcs is off', function () {
    // Consistent with the value-set path: company_id fields on the
    // bulk-edit form are silently dropped when FMCS is off, so the
    // matching null checkbox must also be a no-op.
    $this->settings->disableMultipleFullCompanySupport();
    $existingCompany = Company::factory()->create();
    $target = Location::factory()->create(['company_id' => $existingCompany->id]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$target->id],
            'null_company_id' => '1',
            'currency' => 'EUR',
        ])
        ->assertRedirect(route('locations.index'))
        ->assertSessionHas('success');

    $fresh = $target->fresh();
    expect($fresh->company_id)->toBe($existingCompany->id);
    expect($fresh->currency)->toBe('EUR');
});

test('scoped editor cannot set parent id to a location outside their scope', function () {
    $this->settings->enableScopedLocationsWithFullMultipleCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $editor = User::factory()->editLocations()->forCompany($companyA)->create();
    $editor->companies()->sync([$companyA->id]);

    $ownLocation = Location::factory()->create(['company_id' => $companyA->id, 'parent_id' => null]);
    $otherTenantParent = Location::factory()->create(['company_id' => $companyB->id]);

    $this->actingAs($editor)
        ->post(route('locations.bulkedit.store'), [
            'ids' => [$ownLocation->id],
            'parent_id' => $otherTenantParent->id,
            'currency' => 'CAD',
        ])
        ->assertRedirect(route('locations.index'));

    $fresh = $ownLocation->fresh();
    expect($fresh->parent_id)->toBeNull('Cross-tenant parent_id must be dropped.');
    expect($fresh->currency)->toBe('CAD', 'Other fields still apply after the parent_id is filtered out.');
});
