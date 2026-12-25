<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\CreateAssetTool;
use App\Mcp\Tools\ListAssetsTool;
use App\Mcp\Tools\ListHistoryTool;
use App\Mcp\Tools\ListUploadsTool;
use App\Mcp\Tools\ShowAssetTool;
use App\Models\Asset;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

/**
 * GHSA-prh9-rm3w-95h7 reporter's claim: MCP tool handlers authorize
 * only by OAuth scope and never re-check user permissions, so a
 * zero-permission user who self-consents to `mcp:write` can call
 * `create_asset`, `show_asset`, `list_history`, `list_uploads`, etc.
 * regardless of their Snipe-IT role.
 *
 * Verify-before-fixing: inspection of `app/Mcp/Tools/*` shows every
 * tool that could be an escalation primitive calls
 * `Gate::allows('create' | 'view' | 'update' | 'delete' | ...,
 * Asset::class)` immediately after the scope check. These tests
 * drive the tool handlers directly with a zero-permission actor to
 * confirm the per-user gate denies, independent of the scope that
 * would have authorized the call at the MCP transport layer.
 */
class ZeroPermUserBlockedByGateTest extends TestCase
{
    private function handleCreate(array $args): ResponseFactory
    {
        return (new CreateAssetTool)->handle(new Request($args));
    }

    private function handleShow(array $args): ResponseFactory
    {
        return (new ShowAssetTool)->handle(new Request($args));
    }

    private function handleList(array $args): ResponseFactory
    {
        return (new ListAssetsTool)->handle(new Request($args));
    }

    public function test_zero_permission_user_cannot_create_asset_via_mcp(): void
    {
        $actor = User::factory()->create(['permissions' => json_encode([])]);
        $this->actingAs($actor);

        $response = $this->handleCreate([
            'name' => 'XV-WRITE-ESCALATION',
            'model_id' => 1,
            'status_id' => 1,
            'asset_tag' => 'XVTAG-77341',
        ]);

        $this->assertTrue(
            $response->responses()->first()->isError(),
            'Zero-permission actor must get an error response from create_asset',
        );
        $this->assertDatabaseMissing('assets', ['asset_tag' => 'XVTAG-77341']);
    }

    public function test_zero_permission_user_cannot_show_asset_via_mcp(): void
    {
        $asset = Asset::factory()->create([
            'notes' => 'admin-only-notes-marker-9cv2',
        ]);

        $actor = User::factory()->create(['permissions' => json_encode([])]);
        $this->actingAs($actor);

        $response = $this->handleShow(['id' => $asset->id]);

        $this->assertTrue(
            $response->responses()->first()->isError(),
            'Zero-permission actor must get an error response from show_asset',
        );
    }

    public function test_zero_permission_user_cannot_list_assets_via_mcp(): void
    {
        Asset::factory()->create();

        $actor = User::factory()->create(['permissions' => json_encode([])]);
        $this->actingAs($actor);

        $response = $this->handleList([]);

        $this->assertTrue(
            $response->responses()->first()->isError(),
            'Zero-permission actor must get an error response from list_assets',
        );
    }

    public function test_zero_permission_user_cannot_list_history_via_mcp(): void
    {
        $asset = Asset::factory()->create();

        $actor = User::factory()->create(['permissions' => json_encode([])]);
        $this->actingAs($actor);

        $response = (new ListHistoryTool)->handle(new Request([
            'object_type' => 'asset',
            'id' => $asset->id,
        ]));

        $this->assertTrue(
            $response->responses()->first()->isError(),
            'Zero-permission actor must get an error response from list_history',
        );
    }

    public function test_zero_permission_user_cannot_list_uploads_via_mcp(): void
    {
        $asset = Asset::factory()->create();

        $actor = User::factory()->create(['permissions' => json_encode([])]);
        $this->actingAs($actor);

        $response = (new ListUploadsTool)->handle(new Request([
            'object_type' => 'assets',
            'id' => $asset->id,
        ]));

        $this->assertTrue(
            $response->responses()->first()->isError(),
            'Zero-permission actor must get an error response from list_uploads',
        );
    }
}
