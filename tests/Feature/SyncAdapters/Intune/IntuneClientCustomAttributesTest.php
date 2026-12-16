<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\SyncAdapters\Intune\IntuneAdapter;
use App\SyncAdapters\Intune\IntuneClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntuneClientCustomAttributesTest extends TestCase
{
    private const GRAPH = 'https://graph.microsoft.com';

    private function client(string $base = self::GRAPH): IntuneClient
    {
        return new IntuneClient(
            graphBaseUrl: $base,
            loginBaseUrl: 'https://login.microsoftonline.com',
            tenantId: 'test-tenant',
            clientId: 'test-client',
            clientSecret: 'test-secret',
        );
    }

    /** @param array<string, mixed> $responses */
    private function fakeGraph(array $responses): void
    {
        Http::preventStrayRequests();
        Http::fake(array_merge([
            'https://login.microsoftonline.com/*' => Http::response([
                'access_token' => 'test-token',
                'expires_in' => 3600,
            ]),
        ], $responses));
    }

    public function test_lists_custom_attribute_definitions_across_pages(): void
    {
        $base = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([
            $base => Http::response([
                'value' => [['id' => 'script-1', 'customAttributeName' => 'Inventory Code']],
                '@odata.nextLink' => $base.'?$skiptoken=page2',
            ]),
            $base.'?*' => Http::response([
                'value' => [['id' => 'script-2', 'customAttributeName' => 'Location Code']],
            ]),
        ]);

        $scripts = $this->client()->customAttributeScripts();

        $this->assertSame(['script-1', 'script-2'], array_column($scripts, 'id'));
        Http::assertSentCount(3); // OAuth token + two Graph pages
    }

    public function test_requests_device_results_with_managed_device_expansion(): void
    {
        $this->fakeGraph([
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts/script-1/deviceRunStates*' => Http::response([
                'value' => [[
                    'runState' => 'success',
                    'resultMessage' => 'asset-123',
                    'managedDevice' => ['id' => 'device-1'],
                ]],
            ]),
        ]);

        $results = $this->client()->customAttributeDeviceResults('script-1');
        $this->assertSame('device-1', $results[0]['managedDevice']['id']);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/deviceRunStates')
            && str_contains(urldecode($request->url()), '$expand=managedDevice'));
    }

    public function test_indexes_successful_values_and_ignores_failed_or_missing_results(): void
    {
        $this->fakeGraph([
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts' => Http::response([
                'value' => [
                    ['id' => 'script-1', 'customAttributeName' => 'Inventory Code'],
                    ['id' => 'script-2', 'customAttributeName' => 'Support Reference'],
                ],
            ]),
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts/script-1/deviceRunStates*' => Http::response([
                'value' => [
                    ['runState' => 'success', 'resultMessage' => "  A-123\n", 'managedDevice' => ['id' => 'device-1']],
                    ['runState' => 'success', 'resultMessage' => '0', 'managedDevice' => ['id' => 'device-2']],
                    ['runState' => 'fail', 'resultMessage' => 'error', 'managedDevice' => ['id' => 'device-3']],
                    ['runState' => 'success', 'resultMessage' => '', 'managedDevice' => ['id' => 'device-4']],
                    ['runState' => 'success', 'resultMessage' => 'orphan'],
                ],
            ]),
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts/script-2/deviceRunStates*' => Http::response([
                'value' => [
                    ['runState' => 'success', 'resultMessage' => 'ref-456', 'managedDevice' => ['id' => 'device-1']],
                ],
            ]),
        ]);

        $this->assertSame([
            'device-1' => ['Inventory Code' => 'A-123', 'Support Reference' => 'ref-456'],
            'device-2' => ['Inventory Code' => '0'],
        ], $this->client()->customAttributesByDevice());
    }

    public function test_empty_script_collection_returns_empty_index(): void
    {
        $this->fakeGraph([
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts' => Http::response(['value' => []]),
        ]);

        $this->assertSame([], $this->client()->customAttributesByDevice());
    }

    public function test_permission_denied_raises_an_http_exception(): void
    {
        $this->fakeGraph([
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts' => Http::response([
                'error' => ['code' => 'Forbidden'],
            ], 403),
        ]);

        $this->expectException(\Illuminate\Http\Client\RequestException::class);
        $this->client()->customAttributeScripts();
    }

    public function test_rejects_invalid_graph_collection_payload(): void
    {
        $this->fakeGraph([
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts' => Http::response(['unexpected' => true]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->client()->customAttributeScripts();
    }

    public function test_rejects_repeated_pagination_cursor(): void
    {
        $base = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([
            $base => Http::response(['value' => [], '@odata.nextLink' => $base]),
        ]);

        $this->expectException(\RuntimeException::class);
        $this->client()->customAttributeScripts();
    }

    public function test_pagination_never_sends_token_to_external_host(): void
    {
        $base = self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts';
        $this->fakeGraph([
            $base => Http::response([
                'value' => [],
                '@odata.nextLink' => 'https://untrusted.example/steal',
            ]),
        ]);

        try {
            $this->client()->customAttributeScripts();
        } catch (\RuntimeException $exception) {
            // The client may reject or safely rebase the cursor.
        }

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'untrusted.example'));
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
