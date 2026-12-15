<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\SyncAdapters\Intune\IntuneAdapter;
use App\SyncAdapters\Intune\IntuneClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntuneCustomAttributesExtendedTest extends TestCase
{
    private const GRAPH = 'https://graph.microsoft.com';

    private function client(string $base = self::GRAPH): IntuneClient
    {
        return new IntuneClient(
            graphBaseUrl: $base,
            loginBaseUrl: 'https://login.microsoftonline.com',
            tenantId: 'tenant-test',
            clientId: 'client-test',
            clientSecret: 'secret-test',
        );
    }

    /** @param array<string, mixed> $routes */
    private function fakeGraph(array $routes): void
    {
        Http::preventStrayRequests();
        Http::fake(array_merge([
            'https://login.microsoftonline.com/*' => Http::response([
                'access_token' => 'token-test', 'expires_in' => 3600,
            ]),
        ], $routes));
    }

    public function test_checkbox_is_declared_optional_and_generic(): void
    {
        $adapter = (new \ReflectionClass(IntuneAdapter::class))->newInstanceWithoutConstructor();
        $field = collect($adapter->settingsSchema())->firstWhere('key', 'fetch_custom_attributes');

        $this->assertIsArray($field);
        $this->assertSame('checkbox', $field['type']);
        $this->assertFalse($field['required']);
        $this->assertStringContainsString('DeviceManagementScripts.Read.All', $field['help']);
    }

    public function test_failed_and_missing_results_are_not_added_to_device_index(): void
    {
        $root = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([
            $root => Http::response(['value' => [['id' => 's1', 'customAttributeName' => 'Inventory Code']]]),
            $root.'/s1/deviceRunStates*' => Http::response(['value' => [
                ['runState' => 'fail', 'resultMessage' => 'error', 'managedDevice' => ['id' => 'd1']],
                ['runState' => 'pending', 'resultMessage' => 'pending', 'managedDevice' => ['id' => 'd2']],
                ['runState' => 'success', 'resultMessage' => '  ', 'managedDevice' => ['id' => 'd3']],
                ['runState' => 'success', 'resultMessage' => 'orphan'],
                ['runState' => 'success', 'resultMessage' => ['unexpected'], 'managedDevice' => ['id' => 'd4']],
            ]]),
        ]);

        $this->assertSame([], $this->client()->customAttributesByDevice());
    }

    public function test_successful_zero_is_preserved_as_a_valid_generic_attribute(): void
    {
        $root = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([
            $root => Http::response(['value' => [['id' => 's1', 'customAttributeName' => 'Numeric Status']]]),
            $root.'/s1/deviceRunStates*' => Http::response(['value' => [[
                'runState' => 'success', 'resultMessage' => '0', 'managedDevice' => ['id' => 'd1'],
            ]]]),
        ]);

        $this->assertSame(['d1' => ['Numeric Status' => '0']], $this->client()->customAttributesByDevice());
    }

    public function test_duplicate_attribute_names_currently_overwrite_earlier_values(): void
    {
        // Documents existing behavior. Change this test when implementing collision handling.
        $root = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([
            $root => Http::response(['value' => [
                ['id' => 's1', 'customAttributeName' => 'Shared Name'],
                ['id' => 's2', 'customAttributeName' => 'Shared Name'],
            ]]),
            $root.'/s1/deviceRunStates*' => Http::response(['value' => [[
                'runState' => 'success', 'resultMessage' => 'first', 'managedDevice' => ['id' => 'd1'],
            ]]]),
            $root.'/s2/deviceRunStates*' => Http::response(['value' => [[
                'runState' => 'success', 'resultMessage' => 'second', 'managedDevice' => ['id' => 'd1'],
            ]]]),
        ]);

        $this->assertSame(['d1' => ['Shared Name' => 'second']], $this->client()->customAttributesByDevice());
    }

    public function test_http_403_propagates_to_adapter_error_boundary(): void
    {
        $root = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([$root => Http::response(['error' => ['code' => 'Forbidden']], 403)]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);
        $this->client()->customAttributesByDevice();
    }

    public function test_invalid_next_link_fails_without_sending_bearer_to_external_host(): void
    {
        $root = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([$root => Http::response([
            'value' => [], '@odata.nextLink' => 'not-a-valid-absolute-cursor',
        ])]);

        try {
            $this->client()->customAttributeScripts();
            $this->fail('Expected invalid cursor exception');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('cursor', strtolower($exception->getMessage()));
        }
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'untrusted.example'));
    }

    public function test_uses_configured_sovereign_graph_host(): void
    {
        $base = 'https://graph.microsoft.us';
        $root = $base.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([$root => Http::response(['value' => []])]);

        $this->assertSame([], $this->client($base)->customAttributeScripts());
        Http::assertSent(fn (Request $request) => $request->url() === $root);
    }
}
