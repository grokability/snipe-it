<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\Intune\IntuneAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Http\Request;
use ReflectionClass;
use ReflectionProperty;
use Tests\TestCase;

/**
 * Integration tests for automatic Intune Custom Extras mappings.
 * Run only against a disposable, isolated .env.testing database.
 */
class IntuneCustomExtraMappingTest extends TestCase
{
    private function adapter(): IntuneAdapter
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

    private function instanceId(IntuneAdapter $adapter): int
    {
        $property = new ReflectionProperty(SyncAdapter::class, 'instance');

        return $property->getValue($adapter)->id;
    }

    /**
     * Simulate the existing Snipe-IT form using the actual adapter slug.
     *
     * @param array<string, string> $paths
     * @param array<string, string> $mappings
     */
    private function saveExtras(IntuneAdapter $adapter, array $paths, array $mappings = []): void
    {
        $property = new ReflectionProperty(SyncAdapter::class, 'instance');
        $instance = $property->getValue($adapter);
        $slug = $instance->slug;

        $request = Request::create('/admin/sync-adapters', 'POST', [
            $slug.'_field_paths' => $paths,
            $slug.'_mapping' => $mappings,
        ]);

        $adapter->saveConfig($request);
    }

    public function test_new_custom_extra_creates_pull_mapping(): void
    {
        $adapter = $this->adapter();
        $id = $this->instanceId($adapter);

        $this->saveExtras($adapter, [
            'custom:42' => 'customAttributes.Inventory Reference',
        ]);

        $this->assertSame('custom:42', SyncAdapterConfig::get($id, 'mapping.custom:42'));
        $this->assertSame('pull', SyncAdapterConfig::get($id, 'direction.custom:42'));
    }

    public function test_explicit_skip_is_preserved_after_saving_again(): void
    {
        $adapter = $this->adapter();
        $id = $this->instanceId($adapter);
        $paths = ['custom:42' => 'customAttributes.Inventory Reference'];
        $this->saveExtras($adapter, $paths);

        // The UI submits the explicitly selected target on the next save.
        $this->saveExtras($adapter, $paths, ['custom:42' => 'skip']);

        $this->assertSame('skip', SyncAdapterConfig::get($id, 'mapping.custom:42'));
    }

    public function test_existing_non_default_target_is_not_overwritten(): void
    {
        $adapter = $this->adapter();
        $id = $this->instanceId($adapter);
        $paths = ['custom:42' => 'customAttributes.Inventory Reference'];
        $this->saveExtras($adapter, $paths);

        $this->saveExtras($adapter, $paths, ['custom:42' => 'native:notes']);

        $this->assertSame('native:notes', SyncAdapterConfig::get($id, 'mapping.custom:42'));
    }

    public function test_existing_extra_without_mapping_is_not_reactivated(): void
    {
        $adapter = $this->adapter();
        $id = $this->instanceId($adapter);
        $paths = ['custom:42' => 'customAttributes.Inventory Reference'];
        $this->saveExtras($adapter, $paths);

        // Snipe-IT can represent skip as an absent mapping.
        SyncAdapterConfig::forget($id, 'mapping.custom:42');
        $this->saveExtras($adapter, $paths);

        $this->assertNull(SyncAdapterConfig::get($id, 'mapping.custom:42'));
    }
}
