<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\SnipeMCPServer;
use App\Mcp\Tools\DeleteAccessoryTool;
use App\Mcp\Tools\DeleteAssetTool;
use App\Mcp\Tools\DeleteComponentTool;
use App\Mcp\Tools\DeleteConsumableTool;
use App\Mcp\Tools\DeleteLicenseTool;
use App\Mcp\Tools\DeleteUserTool;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\User;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class BulkDeleteFilterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]);
        $this->actingAs(User::factory()->superuser()->create());
    }

    public static function deleteTools(): array
    {
        return [
            'accessory' => [DeleteAccessoryTool::class, Accessory::class],
            'asset' => [DeleteAssetTool::class, Asset::class],
            'component' => [DeleteComponentTool::class, Component::class],
            'consumable' => [DeleteConsumableTool::class, Consumable::class],
            'license' => [DeleteLicenseTool::class, License::class],
            'user' => [DeleteUserTool::class, User::class],
        ];
    }

    #[DataProvider('deleteTools')]
    public function test_rejects_an_unknown_filter_field(string $tool, string $model): void
    {
        $item = $model::factory()->create();

        SnipeMCPServer::tool($tool, ['filter' => ['not_a_field' => 'Finance']])
            ->assertHasErrors([trans('mcp.bulk_filter_field_ignored', ['field' => 'not_a_field'])]);

        $this->assertNotSoftDeleted($item);
    }

    #[DataProvider('deleteTools')]
    public function test_rejects_an_empty_filter(string $tool, string $model): void
    {
        $item = $model::factory()->create();

        SnipeMCPServer::tool($tool, ['filter' => []])
            ->assertHasErrors([trans('mcp.bulk_filter_invalid')]);

        $this->assertNotSoftDeleted($item);
    }

    #[DataProvider('deleteTools')]
    public function test_still_matches_on_a_known_filter_field(string $tool, string $model): void
    {
        $field = $model === User::class ? 'username' : 'name';
        $model::factory()->create([$field => 'bulk-filter-match']);
        $model::factory()->create([$field => 'something-else']);

        SnipeMCPServer::tool($tool, ['filter' => [$field => 'bulk-filter-match']])
            ->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total_matched', 1)->etc());
    }

    public function test_rejects_an_unknown_field_next_to_a_known_one(): void
    {
        User::factory()->create(['username' => 'bulk-filter-match']);

        SnipeMCPServer::tool(DeleteUserTool::class, [
            'filter' => ['username' => 'bulk-filter-match', 'department_name' => 'Finance'],
        ])->assertHasErrors([trans('mcp.bulk_filter_field_ignored', ['field' => 'department_name'])]);
    }

    public function test_rejects_a_known_field_with_an_empty_value(): void
    {
        SnipeMCPServer::tool(DeleteUserTool::class, ['filter' => ['username' => '']])
            ->assertHasErrors([trans('mcp.bulk_filter_field_ignored', ['field' => 'username'])]);
    }

    public function test_commit_with_an_unknown_filter_field_deletes_nothing(): void
    {
        $users = User::factory()->count(2)->create();

        SnipeMCPServer::tool(DeleteUserTool::class, [
            'filter' => ['department_name' => 'Finance'],
            'dry_run' => false,
            'confirm_count' => User::whereKeyNot(auth()->id())->count(),
            'skip_undeletable' => true,
        ])->assertHasErrors([trans('mcp.bulk_filter_field_ignored', ['field' => 'department_name'])]);

        $users->each(fn (User $user) => $this->assertNotSoftDeleted($user));
    }

    public function test_accepts_a_json_encoded_filter(): void
    {
        User::factory()->create(['username' => 'bulk-filter-match']);

        SnipeMCPServer::tool(DeleteUserTool::class, ['filter' => '{"username":"bulk-filter-match"}'])
            ->assertOk()
            ->assertStructuredContent(fn ($json) => $json->where('total_matched', 1)->etc());
    }

    public function test_license_serial_filter_is_rejected_without_view_keys(): void
    {
        $this->actingAs(User::factory()->deleteLicenses()->create());
        License::factory()->create(['serial' => 'SECRET-KEY']);

        SnipeMCPServer::tool(DeleteLicenseTool::class, ['filter' => ['serial' => 'SECRET-KEY']])
            ->assertHasErrors([trans('mcp.bulk_filter_field_ignored', ['field' => 'serial'])]);
    }
}
