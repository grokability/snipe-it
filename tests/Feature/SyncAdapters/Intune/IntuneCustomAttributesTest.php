<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\SyncAdapters\Intune\IntuneClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class IntuneCustomAttributesTest extends TestCase
{
    private const GRAPH = 'https://graph.microsoft.com';

    private function client(): IntuneClient
    {
        return new IntuneClient(
            graphBaseUrl: self::GRAPH,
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
}
