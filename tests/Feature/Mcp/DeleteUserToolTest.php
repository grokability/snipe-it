<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\DeleteUserTool;
use App\Models\Asset;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

class DeleteUserToolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->deleteUsers()->create());
    }

    private function handle(array $args): ResponseFactory
    {
        return (new DeleteUserTool)->handle(new Request($args));
    }

    public function test_deletes_user_by_id()
    {
        $user = User::factory()->create();

        $content = $this->handle(['id' => $user->id])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_deletes_user_by_username()
    {
        $user = User::factory()->create(['username' => 'delete.by.username']);

        $content = $this->handle(['username' => 'delete.by.username'])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_deletes_user_by_email()
    {
        $user = User::factory()->create(['email' => 'delete.by@example.com']);

        $content = $this->handle(['email' => 'delete.by@example.com'])->getStructuredContent();

        $this->assertTrue($content['success']);
        $this->assertSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_response_includes_username()
    {
        $user = User::factory()->create(['username' => 'response.check.mcp']);

        $content = $this->handle(['id' => $user->id])->getStructuredContent();

        $this->assertEquals('response.check.mcp', $content['username']);
    }

    public function test_returns_error_when_user_not_found()
    {
        $this->assertTrue($this->handle(['id' => 999999])->responses()->first()->isError());
    }

    public function test_returns_error_when_deleting_own_account()
    {
        $authUser = auth()->user();

        $response = $this->handle(['id' => $authUser->id]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertNotSoftDeleted('users', ['id' => $authUser->id]);
    }

    public function test_returns_error_when_user_has_assigned_assets()
    {
        $user = User::factory()->create();
        Asset::factory()->assignedToUser($user)->create();

        $response = $this->handle(['id' => $user->id]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_returns_error_when_user_lacks_permission()
    {
        $this->actingAs(User::factory()->create());
        $user = User::factory()->create();

        $this->assertTrue($this->handle(['id' => $user->id])->responses()->first()->isError());
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_users_delete_holder_cannot_soft_delete_an_admin()
    {
        $admin = User::factory()->admin()->create();

        $response = $this->handle(['id' => $admin->id]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
    }

    public function test_users_delete_holder_cannot_soft_delete_a_superuser()
    {
        $superuser = User::factory()->superuser()->create();

        $response = $this->handle(['id' => $superuser->id]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertNotSoftDeleted('users', ['id' => $superuser->id]);
    }

    public function test_demo_lock_blocks_single_delete_for_authorized_actor()
    {
        // Actor normally holds delete + canEditAuthFields on the target,
        // so the demo denial surfaces the demo-mode message rather than
        // the generic not-found probe-safe response.
        config()->set('app.lock_passwords', true);

        $this->actingAs(User::factory()->superuser()->create());
        $user = User::factory()->create();

        $response = $this->handle(['id' => $user->id])->responses()->first();

        $this->assertTrue($response->isError());
        $this->assertNotSoftDeleted('users', ['id' => $user->id]);
    }

    public function test_demo_lock_blocks_bulk_delete(): void
    {
        config()->set('app.lock_passwords', true);

        $this->actingAs(User::factory()->superuser()->create());
        $a = User::factory()->create();
        $b = User::factory()->create();

        $response = $this->handle([
            'ids' => [$a->id, $b->id],
            'dry_run' => false,
        ])->responses()->first();

        $this->assertTrue($response->isError());
        $this->assertNotSoftDeleted('users', ['id' => $a->id]);
        $this->assertNotSoftDeleted('users', ['id' => $b->id]);
    }

    public function test_bulk_delete_by_ids_skips_admin_in_batch()
    {
        $regular = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $response = $this->handle([
            'ids' => [$regular->id, $admin->id],
            'dry_run' => false,
            'skip_undeletable' => true,
        ]);
        $content = $response->getStructuredContent();

        $this->assertSoftDeleted('users', ['id' => $regular->id]);
        $this->assertNotSoftDeleted('users', ['id' => $admin->id]);
        $this->assertEquals(1, $content['deleted_count']);
    }
}
