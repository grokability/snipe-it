<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\UpdateUserTool;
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

    public function test_non_superadmin_cannot_assign_group_ids()
    {
        $user = User::factory()->create();
        $group = Group::factory()->create();

        $response = $this->handle([
            'id' => $user->id,
            'group_ids' => [$group->id],
        ]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertFalse($user->fresh()->groups->contains($group->id));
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
}
