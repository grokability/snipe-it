<?php

namespace Tests\Feature\SyncAdapters\AppleBusinessManager;

use App\Models\Asset;
use App\Models\AssetExternalSource;
use App\Models\AssetModel;
use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\HostInventoryRecord;
use App\SyncAdapters\SyncAdapter;
use Tests\TestCase;

/**
 * Regression for grokability/snipe-it#20353: ABM-created assets must not
 * have Asset Name rewritten on later syncs when Hostname mapping is Skip.
 */
class HostnameSkipPreservesAssetNameTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->rtd()->create();
        AssetModel::factory()->create(['name' => 'MacBook Pro']);
    }

    public function test_does_not_rewrite_renamed_asset_when_hostname_mapping_is_skip(): void
    {
        $instance = SyncAdapterInstance::where('slug', 'abm')->firstOrFail();
        SyncAdapterConfig::put($instance->id, 'mapping.hostname', 'skip');

        $record = $this->abmRecord();

        $asset = SyncAdapter::syncFromRecord($record);
        $this->assertNotNull($asset);
        $this->assertSame('abm-abm-guid-1', $asset->name);

        $asset->name = 'hostname-from-mosyle';
        $asset->save();

        SyncAdapter::syncFromRecord($record);

        $this->assertSame('hostname-from-mosyle', $asset->fresh()->name);
    }

    public function test_does_not_rewrite_renamed_asset_when_hostname_is_null_and_default_name_mapping(): void
    {
        // ABM devices often have no hostname until MDM enrichment. Default
        // hostname -> native:name must not re-apply the shell placeholder
        // on updates when the vendor sends null hostname.
        $record = $this->abmRecord();

        $asset = SyncAdapter::syncFromRecord($record);
        $asset->name = 'curated-by-admin';
        $asset->save();

        SyncAdapter::syncFromRecord($record);

        $this->assertSame('curated-by-admin', $asset->fresh()->name);
    }

    public function test_does_not_rewrite_when_hostname_mapping_is_native_name_but_value_is_shell_placeholder(): void
    {
        $instance = SyncAdapterInstance::where('slug', 'abm')->firstOrFail();
        SyncAdapterConfig::put($instance->id, 'mapping.hostname', 'native:name');

        $record = $this->abmRecord();
        $shellName = 'abm-abm-guid-1';

        $asset = SyncAdapter::syncFromRecord($record);
        $asset->name = 'hostname-from-mosyle';
        $asset->save();

        $recordWithShellHostname = new HostInventoryRecord(
            sourceKey: 'abm',
            sourceId: 'abm-guid-1',
            hostname: $shellName,
            hardwareSerial: 'C02XL1234567',
            hardwareModel: 'MK1E3LL/A',
            manufacturer: 'Apple',
        );

        SyncAdapter::syncFromRecord($recordWithShellHostname);

        $this->assertSame('hostname-from-mosyle', $asset->fresh()->name);
    }

    public function test_abm_shipped_default_hostname_mapping_is_skip_and_preserves_renamed_asset(): void
    {
        $instance = SyncAdapterInstance::where('slug', 'abm')->firstOrFail();
        $this->assertSame('skip', (new \App\SyncAdapters\AppleBusinessManager\AppleBusinessManagerAdapter($instance))->mappingFor('hostname'));

        $record = $this->abmRecord();
        $asset = SyncAdapter::syncFromRecord($record);
        $asset->name = 'hostname-from-mosyle';
        $asset->save();

        SyncAdapter::syncFromRecord(new HostInventoryRecord(
            sourceKey: 'abm',
            sourceId: 'abm-guid-1',
            hostname: 'abm-abm-guid-1',
            hardwareSerial: 'C02XL1234567',
            hardwareModel: 'MK1E3LL/A',
            manufacturer: 'Apple',
        ));

        $this->assertSame('hostname-from-mosyle', $asset->fresh()->name);
    }

    public function test_does_not_rewrite_when_hostname_matches_synthetic_shell_placeholder(): void
    {
        $instance = SyncAdapterInstance::where('slug', 'abm')->firstOrFail();
        SyncAdapterConfig::put($instance->id, 'mapping.hostname', 'skip');

        $record = $this->abmRecord();
        $shellName = 'abm-abm-guid-1';

        $asset = SyncAdapter::syncFromRecord($record);
        $asset->name = 'hostname-from-mosyle';
        $asset->save();

        AssetExternalSource::where('asset_id', $asset->id)->where('source', 'abm')->firstOrFail();

        // Simulate ABM (or stale MDM) reporting the synthetic shell name as hostname.
        $recordWithShellHostname = new HostInventoryRecord(
            sourceKey: 'abm',
            sourceId: 'abm-guid-1',
            hostname: $shellName,
            hardwareSerial: 'C02XL1234567',
            hardwareModel: 'MK1E3LL/A',
            manufacturer: 'Apple',
        );

        SyncAdapter::syncFromRecord($recordWithShellHostname);

        $this->assertSame('hostname-from-mosyle', $asset->fresh()->name);
    }

    private function abmRecord(): HostInventoryRecord
    {
        return new HostInventoryRecord(
            sourceKey: 'abm',
            sourceId: 'abm-guid-1',
            hostname: null,
            hardwareSerial: 'C02XL1234567',
            hardwareModel: 'MK1E3LL/A',
            manufacturer: 'Apple',
        );
    }
}