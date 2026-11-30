<?php

namespace Tests\Feature\Mcp;

use App\Enums\McpScope;
use App\Mcp\Tools\DeleteAssetTool;
use App\Mcp\Tools\DeleteMaintenanceTool;
use App\Mcp\Tools\DeleteMaintenanceTypeTool;
use App\Mcp\Tools\ShowAssetTool;
use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Laravel\Passport\Passport;
use Tests\TestCase;

/**
 * Pins the per-tool Passport scope enforcement wired via SnipeMcpTool.
 *
 * The suite covers three behaviors:
 *   1. A token that carries the required scope passes the check and
 *      the tool's existing policy gates run as before.
 *   2. A token that carries a different scope (even multiple) is
 *      refused with a scope_denied error. Exact-match semantics.
 *   3. Test contexts that use the plain `actingAs()` helper, which
 *      does not attach a Passport token, continue to work. This lets
 *      the existing MCP test suite call tools without a token-issuance
 *      step while real production requests still get the enforcement.
 */
class McpScopeEnforcementTest extends TestCase
{
    private function callShow(array $args): ResponseFactory
    {
        return (new ShowAssetTool)->handle(new Request($args));
    }

    private function callDelete(array $args): ResponseFactory
    {
        return (new DeleteAssetTool)->handle(new Request($args));
    }

    public function test_read_scope_is_sufficient_for_show_asset(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->viewAssets()->create(), [McpScope::Read->value]);

        $response = $this->callShow(['id' => $asset->id]);

        $this->assertFalse($response->responses()->first()->isError());
    }

    public function test_write_scope_cannot_call_a_read_tool(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->viewAssets()->create(), [McpScope::Write->value]);

        $response = $this->callShow(['id' => $asset->id]);

        $this->assertTrue($response->responses()->first()->isError());
    }

    public function test_delete_scope_cannot_call_a_read_tool_even_with_full_permissions(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->superuser()->create(), [McpScope::Delete->value]);

        $response = $this->callShow(['id' => $asset->id]);

        $this->assertTrue($response->responses()->first()->isError());
    }

    public function test_read_scope_cannot_call_a_delete_tool(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->superuser()->create(), [McpScope::Read->value]);

        $response = $this->callDelete(['id' => $asset->id]);

        $this->assertTrue($response->responses()->first()->isError());
        $this->assertDatabaseHas('assets', ['id' => $asset->id, 'deleted_at' => null]);
    }

    public function test_delete_scope_plus_delete_permission_can_delete(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->deleteAssets()->create(), [McpScope::Delete->value]);

        $response = $this->callDelete(['id' => $asset->id]);

        $this->assertFalse($response->responses()->first()->isError());
        $this->assertSoftDeleted('assets', ['id' => $asset->id]);
    }

    public function test_multiple_scopes_on_token_allow_matching_tools(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(
            User::factory()->deleteAssets()->viewAssets()->create(),
            [McpScope::Read->value, McpScope::Delete->value],
        );

        $this->assertFalse($this->callShow(['id' => $asset->id])->responses()->first()->isError());
        $this->assertFalse($this->callDelete(['id' => $asset->id])->responses()->first()->isError());
    }

    /**
     * Regular actingAs() path. No Passport token attached. The MCP
     * suite as a whole relies on this short-circuit so individual
     * tool tests do not have to set up a token for every case.
     */
    public function test_acting_as_without_passport_skips_scope_check(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAs(User::factory()->viewAssets()->create());

        $response = $this->callShow(['id' => $asset->id]);

        $this->assertFalse($response->responses()->first()->isError());
    }

    public function test_token_with_no_mcp_scopes_is_refused(): void
    {
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->superuser()->create(), []);

        $response = $this->callShow(['id' => $asset->id]);

        $this->assertTrue($response->responses()->first()->isError());
    }

    public function test_delete_maintenance_requires_delete_scope_not_write(): void
    {
        // Every `delete_*` tool belongs to McpScope::Delete per the
        // capability model in app/Mcp/README.md. Pins the label on
        // delete_maintenance so a future refactor of ToolScopeMap
        // can't silently drift it back under Write.
        $maintenance = Maintenance::factory()->create();

        $this->actingAsForApi(User::factory()->editAssets()->create(), [McpScope::Write->value]);
        $writeResponse = (new DeleteMaintenanceTool)->handle(new Request(['id' => $maintenance->id]));
        $this->assertTrue($writeResponse->responses()->first()->isError());
        $this->assertDatabaseHas('maintenances', ['id' => $maintenance->id, 'deleted_at' => null]);

        $this->actingAsForApi(User::factory()->editAssets()->create(), [McpScope::Delete->value]);
        $deleteResponse = (new DeleteMaintenanceTool)->handle(new Request(['id' => $maintenance->id]));
        $this->assertFalse($deleteResponse->responses()->first()->isError());
        $this->assertSoftDeleted('maintenances', ['id' => $maintenance->id]);
    }

    public function test_delete_maintenance_type_requires_delete_scope_not_write(): void
    {
        $type = MaintenanceType::factory()->create();

        $this->actingAsForApi(User::factory()->superuser()->create(), [McpScope::Write->value]);
        $writeResponse = (new DeleteMaintenanceTypeTool)->handle(new Request(['id' => $type->id]));
        $this->assertTrue($writeResponse->responses()->first()->isError());
        $this->assertDatabaseHas('maintenance_types', ['id' => $type->id, 'deleted_at' => null]);

        $this->actingAsForApi(User::factory()->superuser()->create(), [McpScope::Delete->value]);
        $deleteResponse = (new DeleteMaintenanceTypeTool)->handle(new Request(['id' => $type->id]));
        $this->assertFalse($deleteResponse->responses()->first()->isError());
        $this->assertSoftDeleted('maintenance_types', ['id' => $type->id]);
    }

    public function test_session_scope_alone_cannot_call_a_capability_tool(): void
    {
        // McpScope::Session (`mcp:use`) is the connect-and-discover
        // scope. It passes the handshake middleware so tools/list
        // works, but per-tool exact-match still blocks capability
        // calls. This is the layered design: a session-only client
        // can enumerate but cannot execute.
        $asset = Asset::factory()->create();
        $this->actingAsForApi(User::factory()->viewAssets()->create(), [McpScope::Session->value]);

        $response = $this->callShow(['id' => $asset->id]);

        $this->assertTrue($response->responses()->first()->isError());
    }
}
