<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\Intune\IntuneAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Request as FormRequest;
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
class IntuneAdapterCustomAttributesTest extends TestCase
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

    private function mappingAdapter(): IntuneAdapter
    {
        $instance = new SyncAdapterInstance;
        $instance->slug = 'intune-mapping-test';
        $instance->adapter_type = 'intune';
        $instance->label = 'Intune mapping test';
        $instance->active = false;
        $instance->config = [];
        $instance->save();

        $adapter = (new ReflectionClass(IntuneAdapter::class))->newInstanceWithoutConstructor();
        $property = new ReflectionProperty(SyncAdapter::class, 'instance');
        $property->setValue($adapter, $instance);

        return $adapter;
    }

    private function mappingInstanceId(IntuneAdapter $adapter): int
    {
        $property = new ReflectionProperty(SyncAdapter::class, 'instance');

        return $property->getValue($adapter)->id;
    }

    private function saveMappingExtras(IntuneAdapter $adapter, array $paths, array $mappings = []): void
    {
        $property = new ReflectionProperty(SyncAdapter::class, 'instance');
        $instance = $property->getValue($adapter);
        $slug = $instance->slug;

        $request = FormRequest::create('/admin/sync-adapters', 'POST', [
            $slug.'_field_paths' => $paths,
            $slug.'_mapping' => $mappings,
        ]);

        $adapter->saveConfig($request);
    }

    public function test_new_custom_extra_creates_pull_mapping(): void
    {
        $adapter = $this->mappingAdapter();
        $id = $this->mappingInstanceId($adapter);

        $this->saveMappingExtras($adapter, [
            'custom:42' => 'customAttributes.Inventory Reference',
        ]);

        $this->assertSame('custom:42', SyncAdapterConfig::get($id, 'mapping.custom:42'));
        $this->assertSame('pull', SyncAdapterConfig::get($id, 'direction.custom:42'));
    }

    public function test_explicit_skip_is_preserved_after_saving_again(): void
    {
        $adapter = $this->mappingAdapter();
        $id = $this->mappingInstanceId($adapter);
        $paths = ['custom:42' => 'customAttributes.Inventory Reference'];
        $this->saveMappingExtras($adapter, $paths);

        // The UI submits the explicitly selected target on the next save.
        $this->saveMappingExtras($adapter, $paths, ['custom:42' => 'skip']);

        $this->assertSame('skip', SyncAdapterConfig::get($id, 'mapping.custom:42'));
    }

    public function test_existing_non_default_target_is_not_overwritten(): void
    {
        $adapter = $this->mappingAdapter();
        $id = $this->mappingInstanceId($adapter);
        $paths = ['custom:42' => 'customAttributes.Inventory Reference'];
        $this->saveMappingExtras($adapter, $paths);

        $this->saveMappingExtras($adapter, $paths, ['custom:42' => 'native:notes']);

        $this->assertSame('native:notes', SyncAdapterConfig::get($id, 'mapping.custom:42'));
    }

    public function test_existing_extra_without_mapping_is_not_reactivated(): void
    {
        $adapter = $this->mappingAdapter();
        $id = $this->mappingInstanceId($adapter);
        $paths = ['custom:42' => 'customAttributes.Inventory Reference'];
        $this->saveMappingExtras($adapter, $paths);

        // Snipe-IT can represent skip as an absent mapping.
        SyncAdapterConfig::forget($id, 'mapping.custom:42');
        $this->saveMappingExtras($adapter, $paths);

        $this->assertNull(SyncAdapterConfig::get($id, 'mapping.custom:42'));
    }
}
