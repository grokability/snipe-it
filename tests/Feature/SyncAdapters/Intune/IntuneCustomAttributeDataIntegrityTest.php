<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\Intune\IntuneAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use ReflectionClass;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Regression tests for optional Intune custom attribute failures.
 * Use a disposable .env.testing database. No live Graph calls are made.
 *
 * The absence assertion deliberately catches null-valued mapped extras:
 * a null can otherwise reach the asset writer and clear a stored value.
 */
class IntuneCustomAttributeDataIntegrityTest extends TestCase
{
    private const GRAPH = 'https://graph.microsoft.com';

    private function adapter(): IntuneAdapter
    {
        $instance = new SyncAdapterInstance;
        $instance->slug = 'intune-data-integrity-test';
        $instance->adapter_type = 'intune';
        $instance->label = 'Intune data integrity test';
        $instance->active = false;
        $instance->config = [];
        $instance->save();

        $id = $instance->id;
        SyncAdapterConfig::put($id, 'url', self::GRAPH);
        SyncAdapterConfig::put($id, 'tenant_id', 'test-tenant');
        SyncAdapterConfig::put($id, 'client_id', 'test-client');
        SyncAdapterConfig::put($id, 'client_secret', Crypt::encrypt('test-secret'));
        SyncAdapterConfig::put($id, 'fetch_custom_attributes', '1');
        SyncAdapterConfig::put($id, 'field_paths', json_encode([
            'custom:42' => 'customAttributes.Inventory Reference',
        ]));
        SyncAdapterConfig::put($id, 'mapping.custom:42', 'custom:42');
        SyncAdapterConfig::put($id, 'direction.custom:42', 'pull');

        $adapter = (new ReflectionClass(IntuneAdapter::class))->newInstanceWithoutConstructor();
        (new ReflectionProperty(SyncAdapter::class, 'instance'))->setValue($adapter, $instance);

        return $adapter;
    }

    private function fakeGraph(int $customStatus): void
    {
        Http::preventStrayRequests();
        Http::fake([
            'https://login.microsoftonline.com/*' => Http::response([
                'access_token' => 'fake-token', 'expires_in' => 3600,
            ]),
            self::GRAPH.'/beta/deviceManagement/deviceCustomAttributeShellScripts*' => Http::response(
                $customStatus === 200 ? ['value' => []] : ['error' => ['code' => 'Forbidden']],
                $customStatus
            ),
            self::GRAPH.'/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [[
                    'id' => 'managed-device-1',
                    'deviceName' => 'TEST-DEVICE-001',
                    'serialNumber' => 'TEST-SERIAL-001',
                    'operatingSystem' => 'macOS',
                    'manufacturer' => 'Apple',
                    'model' => 'Test model',
                ]],
            ]),
        ]);
    }

    public function test_regular_inventory_continues_after_custom_attribute_http_403(): void
    {
        $adapter = $this->adapter();
        $this->fakeGraph(403);

        $records = iterator_to_array($adapter->pull(), false);

        $this->assertCount(1, $records);
        $this->assertSame('TEST-DEVICE-001', $records[0]->hostname);
        $this->assertSame('TEST-SERIAL-001', $records[0]->hardwareSerial);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/deviceCustomAttributeShellScripts'));
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/managedDevices'));
    }

    public function test_graph_failure_does_not_emit_null_for_mapped_custom_field(): void
    {
        $adapter = $this->adapter();
        $this->fakeGraph(403);

        $records = iterator_to_array($adapter->pull(), false);
        $this->assertCount(1, $records);

        // This is an intentional safety regression assertion. It can fail
        // against the current implementation if applyAdminExtras() emits
        // custom:42 => null. Fix that behavior before trusting asset writes.
        $this->assertArrayNotHasKey('custom:42', $records[0]->extra);
    }

    public function test_missing_successful_custom_results_do_not_emit_null_mapping(): void
    {
        $adapter = $this->adapter();
        $this->fakeGraph(200);

        $records = iterator_to_array($adapter->pull(), false);
        $this->assertCount(1, $records);
        $this->assertArrayNotHasKey('custom:42', $records[0]->extra);
    }
}
