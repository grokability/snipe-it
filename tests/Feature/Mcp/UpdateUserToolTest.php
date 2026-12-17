<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\UpdateUserTool;
use App\Models\Company;
use App\Models\Department;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

class UpdateUserToolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->editUsers()->create());
    }

    private function handle(array $args): ResponseFactory
    {
        return (new UpdateUserTool)->handle(new Request($args));
    }

    public function test_updates_user_by_id()
    {
        $user = User::factory()->create(['first_name' => 'Old']);

        $content = $this->handle([
            'id' => $user->id,
            'first_name' => 'New',
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'first_name' => 'New']);
    }

    public function test_updates_user_by_username()
    {
        $user = User::factory()->create(['username' => 'lookup.by.username', 'jobtitle' => 'Old Title']);

        $content = $this->handle([
            'username' => 'lookup.by.username',
            'jobtitle' => 'New Title',
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'jobtitle' => 'New Title']);
    }

    public function test_updates_user_by_email()
    {
        $user = User::factory()->create(['email' => 'update.by@example.com', 'jobtitle' => 'Old Title']);

        $content = $this->handle([
            'email' => 'update.by@example.com',
            'jobtitle' => 'Senior Engineer',
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'jobtitle' => 'Senior Engineer']);
    }

    public function test_renames_username_via_new_username()
    {
        $user = User::factory()->create(['username' => 'old.username.mcp']);

        $content = $this->handle([
            'username' => 'old.username.mcp',
            'new_username' => 'new.username.mcp',
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertEquals('new.username.mcp', $content['username']);
        $this->assertDatabaseHas('users', ['id' => $user->id, 'username' => 'new.username.mcp']);
    }

    public function test_updates_email_via_new_email()
    {
        $user = User::factory()->create(['email' => 'before@example.com']);

        $this->handle([
            'id' => $user->id,
            'new_email' => 'after@example.com',
        ]);

        $this->assertDatabaseHas('users', ['id' => $user->id, 'email' => 'after@example.com']);
    }

    public function test_updates_password()
    {
        $user = User::factory()->create();

        $this->handle([
            'id' => $user->id,
            'password' => 'newpassword99',
        ]);

        $this->assertTrue(Hash::check('newpassword99', $user->fresh()->password));
    }

    public function test_demo_lock_blocks_auth_field_edits_even_for_authorized_actor()
    {
        // The actor normally holds canEditAuthFields on this target, so
        // the denial surfaces the demo-mode message rather than a
        // generic permission error. Matches the REST path's composition
        // of canEditAuthFields with editableOnDemo.
        config()->set('app.lock_passwords', true);

        $user = User::factory()->create(['email' => 'before@example.com']);
        $originalPassword = $user->password;

        $this->actingAs(User::factory()->superuser()->create());

        $response = $this->handle([
            'id' => $user->id,
            'password' => 'newpassword99',
        ])->responses()->first();

        $this->assertTrue($response->isError());
        $this->assertSame($originalPassword, $user->fresh()->password);
    }

    public function test_demo_lock_does_not_block_non_auth_field_edits()
    {
        // first_name is not in GATED_AUTH_FIELDS, so the demo lock does
        // not apply. Same as the REST path.
        config()->set('app.lock_passwords', true);

        $user = User::factory()->create(['first_name' => 'Old']);
        $this->actingAs(User::factory()->superuser()->create());

        $this->handle([
            'id' => $user->id,
            'first_name' => 'New',
        ]);

        $this->assertSame('New', $user->fresh()->first_name);
    }

    public function test_updates_multiple_fields_at_once()
    {
        $user = User::factory()->create();
        $department = Department::factory()->create();
        $location = Location::factory()->create();

        $this->handle([
            'id' => $user->id,
            'jobtitle' => 'Team Lead',
            'phone' => '555-9999',
            'department_id' => $department->id,
            'location_id' => $location->id,
        ]);

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'jobtitle' => 'Team Lead',
            'phone' => '555-9999',
            'department_id' => $department->id,
            'location_id' => $location->id,
        ]);
    }

    public function test_returns_error_when_user_not_found()
    {
        $this->assertTrue($this->handle([
            'id' => 999999,
            'first_name' => 'Ghost',
        ])->responses()->first()->isError());
    }

    public function test_returns_error_when_no_identifier_provided()
    {
        $this->assertTrue($this->handle([
            'first_name' => 'No Identifier',
        ])->responses()->first()->isError());
    }

    public function test_response_includes_id_and_username()
    {
        $user = User::factory()->create();

        $content = $this->handle([
            'id' => $user->id,
            'first_name' => 'Updated',
        ])->getStructuredContent();

        $this->assertEquals($user->id, $content['id']);
        $this->assertEquals($user->username, $content['username']);
    }

    // --- canEditAuthFields permission gate ---

    public function test_non_admin_cannot_change_auth_fields_of_admin()
    {
        // Acting user is a plain user (set in setUp); target is an admin
        $admin = User::factory()->admin()->create();

        $response = $this->handle([
            'id' => $admin->id,
            'password' => 'shouldnotwork1',
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertFalse(Hash::check('shouldnotwork1', $admin->fresh()->password));
    }

    public function test_non_admin_cannot_change_auth_fields_of_superuser()
    {
        $superuser = User::factory()->superuser()->create();

        $response = $this->handle([
            'id' => $superuser->id,
            'new_email' => 'hacked@example.com',
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('users', ['id' => $superuser->id, 'email' => 'hacked@example.com']);
    }

    public function test_admin_cannot_change_auth_fields_of_superuser()
    {
        $this->actingAs(User::factory()->admin()->create());
        $superuser = User::factory()->superuser()->create();

        $response = $this->handle([
            'id' => $superuser->id,
            'new_username' => 'hijacked',
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('users', ['id' => $superuser->id, 'username' => 'hijacked']);
    }

    public function test_superuser_can_change_auth_fields_of_any_user()
    {
        $this->actingAs(User::factory()->superuser()->create());
        $target = User::factory()->admin()->create();

        $content = $this->handle([
            'id' => $target->id,
            'new_email' => 'superchanged@example.com',
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('users', ['id' => $target->id, 'email' => 'superchanged@example.com']);
    }

    public function test_non_admin_cannot_set_ldap_import_on_admin_target()
    {
        // ldap_import is an authentication attribute: once set, the target
        // can no longer rotate their password through the web form and
        // forgot-password silently drops. It belongs behind the same gate
        // as password / activated / permissions.
        $admin = User::factory()->admin()->create(['ldap_import' => false]);

        $response = $this->handle([
            'id' => $admin->id,
            'ldap_import' => 1,
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertFalse((bool) $admin->fresh()->ldap_import);
    }

    public function test_non_admin_can_set_ldap_import_on_same_tier_target()
    {
        // User-manager workflow: a non-admin with users.edit must still
        // be able to toggle ldap_import on another non-admin so the user
        // can reset their password through the web form. The gate only
        // triggers when the target is above the actor's tier.
        $target = User::factory()->create(['ldap_import' => true]);

        $content = $this->handle([
            'id' => $target->id,
            'ldap_import' => 0,
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertFalse((bool) $target->fresh()->ldap_import);
    }

    public function test_non_auth_fields_are_still_updated_even_without_can_edit_auth_fields()
    {
        // A non-admin updating an admin's non-sensitive fields (jobtitle etc.) should still work
        $admin = User::factory()->admin()->create(['jobtitle' => 'Old Title']);

        $content = $this->handle([
            'id' => $admin->id,
            'jobtitle' => 'New Title',
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('users', ['id' => $admin->id, 'jobtitle' => 'New Title']);
    }

    public function test_returns_error_when_user_lacks_permission()
    {
        $this->actingAs(User::factory()->create());
        $user = User::factory()->create();

        $this->assertTrue($this->handle([
            'id' => $user->id,
            'first_name' => 'Should Not Update',
        ])->responses()->first()->isError());
    }

    public function test_superadmin_can_assign_group_ids()
    {
        $this->actingAs(User::factory()->superuser()->create());
        $user = User::factory()->create();
        $group = Group::factory()->create();

        $content = $this->handle([
            'id' => $user->id,
            'group_ids' => [$group->id],
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertContains($group->id, $content['group_ids']);
        $this->assertTrue($user->fresh()->groups->contains($group->id));
    }

    public function test_non_superadmin_group_ids_payload_is_skipped_with_warning_not_a_hard_error()
    {
        // Matches Api\UsersController::update's silent-skip behavior for
        // non-superuser callers. The rest of the update still commits
        // and the response flags the dropped group assignment in a
        // warnings[] entry so the caller knows why their groups didn't
        // land.
        $user = User::factory()->create(['first_name' => 'Old-Name']);
        $group = Group::factory()->create();

        $content = $this->handle([
            'id' => $user->id,
            'first_name' => 'New-Name',
            'group_ids' => [$group->id],
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertArrayHasKey('warnings', $content);
        $this->assertNotEmpty($content['warnings']);
        $this->assertSame('New-Name', $user->fresh()->first_name, 'The non-group portion of the update must still commit.');
        $this->assertFalse($user->fresh()->groups->contains($group->id), 'Group sync must be dropped when the acting user is not a superuser.');
    }

    public function test_company_ids_update_syncs_company_user_pivot(): void
    {
        // Regression for the Rollbar #473319654770 trace. The pre-fix
        // tool wrote $user->company_id directly, which 500s because
        // users.company_id was renamed to users.legacy_company_id when
        // membership moved to the company_user pivot. The fix mirrors
        // Api\UsersController::update's company_ids branch: a full
        // replacement sync routed through
        // syncCompaniesPreservingInvisibleTo.
        $this->actingAs(User::factory()->superuser()->create());
        [$oldCompany, $newCompanyA, $newCompanyB] = Company::factory()->count(3)->create();
        $user = User::factory()->forCompany($oldCompany->id)->create();

        $content = $this->handle([
            'id' => $user->id,
            'company_ids' => [$newCompanyA->id, $newCompanyB->id],
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('company_user', ['user_id' => $user->id, 'company_id' => $newCompanyA->id]);
        $this->assertDatabaseHas('company_user', ['user_id' => $user->id, 'company_id' => $newCompanyB->id]);
        $this->assertDatabaseMissing('company_user', ['user_id' => $user->id, 'company_id' => $oldCompany->id]);
    }

    public function test_company_ids_replacement_preserves_invisible_to_editor_memberships(): void
    {
        // Plural company_ids payload does a full replacement sync, but
        // syncCompaniesPreservingInvisibleTo must keep memberships the
        // editor cannot see. Editor is in [A, B]. Target is in [A, B, C]
        // (C is invisible to editor). Editor sends company_ids=[B]. End
        // state must be [B, C]: A dropped because editor could see it
        // and chose to remove it, B kept because it is in the payload,
        // C kept because it is invisible to the editor.
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB, $companyC] = Company::factory()->count(3)->create();

        $editor = User::factory()->editUsers()->create();
        $editor->companies()->syncWithoutDetaching([$companyA->id, $companyB->id]);
        $this->actingAs($editor);

        $target = User::factory()->create();
        \DB::table('company_user')->insert([
            ['user_id' => $target->id, 'company_id' => $companyA->id],
            ['user_id' => $target->id, 'company_id' => $companyB->id],
            ['user_id' => $target->id, 'company_id' => $companyC->id],
        ]);

        $this->handle([
            'id' => $target->id,
            'company_ids' => [$companyB->id],
        ])->getStructuredContent();

        $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
        $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyB->id]);
        $this->assertDatabaseHas(
            'company_user',
            ['user_id' => $target->id, 'company_id' => $companyC->id],
        );
    }

    public function test_company_ids_rejects_unpermitted_company(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $editor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $this->actingAs($editor);

        $target = User::factory()->forCompany($companyA->id)->create();

        $response = $this->handle([
            'id' => $target->id,
            'company_ids' => [$companyA->id, $companyB->id],
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyB->id]);
    }

    public function test_cross_tenant_company_id_is_rejected(): void
    {
        // Mirror of CreateUserTool::test_cross_tenant_company_id_is_rejected_without_persisting_user.
        // An actor scoped to Company A cannot relocate an existing user
        // into Company B. Fails pre-save, returns an error response, and
        // the target's existing pivot is left untouched.
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $this->actingAs($actor);

        $target = User::factory()->forCompany($companyA->id)->create();

        $response = $this->handle([
            'id' => $target->id,
            'company_ids' => [$companyB->id],
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyB->id]);
        $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
    }

    public function test_update_without_company_id_leaves_pivot_untouched(): void
    {
        $this->actingAs(User::factory()->superuser()->create());
        $company = Company::factory()->create();
        $user = User::factory()->forCompany($company->id)->create();

        $this->handle([
            'id' => $user->id,
            'first_name' => 'Renamed',
        ]);

        $fresh = $user->fresh();
        $this->assertSame('Renamed', $fresh->first_name);
        $this->assertTrue($fresh->companies->contains($company->id));
        $this->assertCount(1, $fresh->companies);
    }

    public function test_group_ids_replaces_existing_groups()
    {
        $this->actingAs(User::factory()->superuser()->create());
        $user = User::factory()->create();
        $oldGroup = Group::factory()->create();
        $newGroup = Group::factory()->create();
        $user->groups()->sync([$oldGroup->id]);

        $this->handle([
            'id' => $user->id,
            'group_ids' => [$newGroup->id],
        ]);

        $freshGroups = $user->fresh()->groups->pluck('id');
        $this->assertContains($newGroup->id, $freshGroups);
        $this->assertNotContains($oldGroup->id, $freshGroups);
    }

    // --------------------------------------------------------------------
    // Floater-promotion gate: `company_ids: []` on update MUST NOT silently
    // strip a user's pivot and promote them to a floater when the acting
    // user is not allowed to grant floater status. Mirrors the equivalent
    // gates on CreateUserTool and SaveUserRequest. Covers strict FMCS,
    // null_company_is_floater mode, self vs other targets, superuser
    // positive controls, pivot-intact-after-rejection regression, and the
    // specific cross-tenant leak the report demonstrated.
    // --------------------------------------------------------------------

    public function test_floater_mode_self_promotion_via_empty_company_ids_is_rejected(): void
    {
        // The reporter's primary attack: company-scoped `users.edit` holder
        // in Company A removes their own pivot via `company_ids: []`.
        // Under null_company_is_floater, that would promote them to an
        // unrestricted floater. Must be rejected before any pivot write.
        $this->settings->enableFloaterMode();

        $companyA = Company::factory()->create();
        $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $this->actingAs($actor);

        $response = $this->handle([
            'id' => $actor->id,
            'company_ids' => [],
        ]);

        $this->assertTrue($response->responses()->first()->isError(), 'Self-floater promotion via empty company_ids must be rejected under floater mode.');
        $this->assertDatabaseHas('company_user', ['user_id' => $actor->id, 'company_id' => $companyA->id]);
        $this->assertCount(1, $actor->fresh()->companies, 'Actor must retain their single original company membership.');
    }

    public function test_strict_fmcs_self_promotion_via_empty_company_ids_is_rejected(): void
    {
        // Strict FMCS (null_company_is_floater OFF): an empty pivot makes
        // the user immediately invisible to the actor's own scope, so
        // SaveUserRequest blocks this end-state via the fmcs_company rule.
        // The MCP update path must apply the same gate.
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();
        $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $this->actingAs($actor);

        $response = $this->handle([
            'id' => $actor->id,
            'company_ids' => [],
        ]);

        $this->assertTrue($response->responses()->first()->isError(), 'Self-floater promotion via empty company_ids must be rejected under strict FMCS.');
        $this->assertDatabaseHas('company_user', ['user_id' => $actor->id, 'company_id' => $companyA->id]);
        $this->assertCount(1, $actor->fresh()->companies);
    }

    public function test_floater_mode_blocks_demoting_other_user_to_floater_via_empty_company_ids(): void
    {
        // Same attack pointed at a different target (not self). A company-
        // scoped editor should not be able to strip ANY user's pivot down
        // to empty, because that promotes the target to a floater the
        // actor is not allowed to grant.
        $this->settings->enableFloaterMode();

        $companyA = Company::factory()->create();
        $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $target = User::factory()->forCompany($companyA->id)->create();
        $this->actingAs($actor);

        $response = $this->handle([
            'id' => $target->id,
            'company_ids' => [],
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
    }

    public function test_strict_fmcs_blocks_demoting_other_user_to_floater_via_empty_company_ids(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $companyA = Company::factory()->create();
        $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $target = User::factory()->forCompany($companyA->id)->create();
        $this->actingAs($actor);

        $response = $this->handle([
            'id' => $target->id,
            'company_ids' => [],
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
    }

    public function test_superuser_can_demote_target_to_floater_via_empty_company_ids(): void
    {
        // Positive control: superusers are exempt from the floater gate on
        // CreateUserTool, same applies here. Admin can legitimately clear
        // a user's pivot to make them a floater.
        $this->settings->enableFloaterMode();

        $companyA = Company::factory()->create();
        $target = User::factory()->forCompany($companyA->id)->create();
        $this->actingAs(User::factory()->superuser()->create());

        $content = $this->handle([
            'id' => $target->id,
            'company_ids' => [],
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
        $this->assertFalse($target->fresh()->companies()->exists(), 'Superuser-cleared pivot leaves target as a true floater.');
    }

    public function test_rejected_self_floater_attempt_does_not_leak_cross_tenant_visibility(): void
    {
        // The full end-to-end consequence the reporter demonstrated:
        // 1) Actor in Company A cannot see users in Company B before the
        //    attempt.
        // 2) Actor attempts self-floater via UpdateUserTool company_ids=[].
        // 3) After rejection, actor STILL cannot see users in Company B.
        //
        // This test defends the actual scope boundary, not just the API
        // error response. A silent partial write (pivot removed even though
        // the response was an error) would still allow the subsequent
        // list_users expansion the reporter demonstrated.
        $this->settings->enableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $actor = User::factory()->editUsers()->forCompany($companyA->id)->create();
        $victima = User::factory()->forCompany($companyA->id)->create(['username' => 'victima']);
        $victimb = User::factory()->forCompany($companyB->id)->create(['username' => 'victimb']);
        $this->actingAs($actor);

        // Pre-condition: actor's User::query() with CompanyableScope only
        // surfaces users whose company_user rows include a company the
        // actor belongs to.
        $visibleBefore = User::query()->whereIn('username', ['victima', 'victimb'])->pluck('username')->sort()->values()->all();
        $this->assertSame(['victima'], $visibleBefore, 'Pre-exploit: actor must only see Company A users.');

        $response = $this->handle([
            'id' => $actor->id,
            'company_ids' => [],
        ]);

        $this->assertTrue($response->responses()->first()->isError(), 'Self-promotion attempt must be rejected.');

        // Post-condition: actor's scope has NOT widened. The pivot survived,
        // the actor is still company-scoped, and users in Company B remain
        // invisible. This is the specific cross-tenant guarantee the
        // reporter showed was violated before the fix.
        $visibleAfter = User::query()->whereIn('username', ['victima', 'victimb'])->pluck('username')->sort()->values()->all();
        $this->assertSame(['victima'], $visibleAfter, 'Post-exploit: actor must STILL only see Company A users.');
    }

    public function test_floater_mode_allows_non_super_to_update_own_companies_to_non_empty_set(): void
    {
        // Positive happy-path control: the gate only fires when the resolved
        // permitted-company set is empty. A non-superuser doing a normal
        // company_ids update that keeps at least one membership succeeds.
        $this->settings->enableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $actor = User::factory()->editUsers()->create();
        $actor->companies()->syncWithoutDetaching([$companyA->id, $companyB->id]);
        $this->actingAs($actor);

        $target = User::factory()->forCompany($companyA->id)->create();

        $content = $this->handle([
            'id' => $target->id,
            'company_ids' => [$companyB->id],
        ])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertDatabaseHas('company_user', ['user_id' => $target->id, 'company_id' => $companyB->id]);
        $this->assertDatabaseMissing('company_user', ['user_id' => $target->id, 'company_id' => $companyA->id]);
    }
}
