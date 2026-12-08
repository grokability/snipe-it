<?php

/**
 * End-to-end coverage for the Sophos Central adapter through
 * SyncAdapter. Fakes the token exchange at id.sophos.com, the whoami
 * tenant discovery on the global API host, and the endpoint list on the
 * discovered regional data host.
 */

namespace Tests\Feature\SyncAdapters\SophosCentral;

use App\Models\Asset;
use App\Models\CustomField;
use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\Models\User;
use App\SyncAdapters\SophosCentral\SophosCentralAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use RuntimeException;

const DATA_HOST = 'https://api-us03.central.sophos.com';

const TENANT_ID = '11111111-2222-3333-4444-555555555555';

beforeEach(function () {
    Statuslabel::factory()->rtd()->create();
});

test('pulls endpoints and creates assets keyed on serial', function () {
    $adapter = configuredAdapter();
    fakeSophos([
        [
            endpoint(id: 'ep-1', serial: 'C02AAA111', hostname: 'mac-one'),
            endpoint(id: 'ep-2', serial: 'C02BBB222', hostname: 'mac-two'),
        ],
    ]);

    foreach ($adapter->pull() as $record) {
        SyncAdapter::syncFromRecord($record);
    }

    $this->assertDatabaseCount('asset_external_sources', 2);
    $this->assertDatabaseHas('asset_external_sources', ['source' => 'sophos_central', 'external_id' => 'C02AAA111']);
    $this->assertDatabaseHas('asset_external_sources', ['source' => 'sophos_central', 'external_id' => 'C02BBB222']);
    $this->assertDatabaseHas('assets', ['serial' => 'C02AAA111', 'name' => 'mac-one']);
});

test('normalized record carries expected fields', function () {
    $adapter = configuredAdapter();
    fakeSophos([
        [
            endpoint(id: 'ep-7', serial: 'C02XYZ789', hostname: 'alice-mbp') + [
                'macAddresses' => ['3c:22:fb:00:11:22', '3c:22:fb:00:11:33'],
                'ipv4Addresses' => ['10.0.0.7'],
                'health' => ['overall' => 'good', 'threats' => ['status' => 'good'], 'services' => ['status' => 'good']],
                'tamperProtectionEnabled' => true,
                'encryption' => ['overallStatus' => 'encrypted'],
                'isolation' => ['status' => 'notIsolated'],
                'associatedPerson' => ['name' => 'Alice Example', 'viaLogin' => 'alice-mbp\\alice'],
                'assignedProducts' => [
                    ['code' => 'interceptX', 'status' => 'installed'],
                    ['code' => 'coreAgent', 'status' => 'installed'],
                    ['code' => 'xdr', 'status' => 'notInstalled'],
                ],
                'group' => ['name' => 'Laptops'],
            ],
        ],
    ]);

    $records = iterator_to_array($adapter->pull(), false);
    expect($records)->toHaveCount(1);
    $record = $records[0];

    expect($record->sourceKey)->toBe('sophos_central');
    expect($record->sourceId)->toBe('C02XYZ789');
    expect($record->hardwareSerial)->toBe('C02XYZ789');
    expect($record->hostname)->toBe('alice-mbp');
    expect($record->hardwareModel)->toBe('macOS computer (model unknown)');
    expect($record->manufacturer)->toBeNull();
    expect($record->primaryMac)->toBe('3c:22:fb:00:11:22');
    expect($record->primaryIp)->toBe('10.0.0.7');
    expect($record->os)->toBe('macOS Tahoe');
    expect($record->osVersion)->toBe('26.6');
    expect($record->lastSeen)->not->toBeNull();
    expect($record->extra['sophos_endpoint_id'])->toBe('ep-7');
    expect($record->extra['sophos_endpoint_type'])->toBe('computer');
    expect($record->extra['sophos_health'])->toBe('good');
    expect($record->extra['sophos_tamper_protection'])->toBeTrue();
    expect($record->extra['sophos_encryption_status'])->toBe('encrypted');
    expect($record->extra['sophos_isolation_status'])->toBe('notIsolated');
    expect($record->extra['sophos_last_user'])->toBe('Alice Example');
    expect($record->extra['sophos_installed_products'])->toBe('coreAgent, interceptX');
    expect($record->extra['sophos_group'])->toBe('Laptops');
});

test('admin defined extras overlay a dot path from the endpoint', function () {
    // An admin maps a Sophos field the adapter doesn't preset (the
    // login name, kept apart from the person's display name) to a
    // Snipe-IT custom field through the Custom Extras widget.
    $customField = CustomField::factory()->create(['element' => 'text', 'name' => 'Sophos login']);
    $adapter = configuredAdapter();
    $instance = SyncAdapterInstance::where('slug', 'sophos_central')->firstOrFail();
    SyncAdapterConfig::put($instance->id, 'field_paths', json_encode([
        'custom:'.$customField->id => 'associatedPerson.viaLogin',
    ]));
    SyncAdapterConfig::put($instance->id, 'mapping.custom:'.$customField->id, 'custom:'.$customField->id);
    fakeSophos([
        [
            endpoint(id: 'ep-9', serial: 'C02LOGIN99') + [
                'associatedPerson' => ['name' => 'Alice Example', 'viaLogin' => 'alice-mbp\\alice'],
            ],
        ],
    ]);

    $record = iterator_to_array($adapter->pull(), false)[0];

    expect($record->extra['custom:'.$customField->id])->toBe('alice-mbp\\alice');
    expect($record->extra['sophos_last_user'])->toBe('Alice Example');
});

test('admin defined extras join the presets in the mapping picker', function () {
    $customField = CustomField::factory()->create(['element' => 'text', 'name' => 'Sophos login']);
    $adapter = configuredAdapter();
    $instance = SyncAdapterInstance::where('slug', 'sophos_central')->firstOrFail();
    SyncAdapterConfig::put($instance->id, 'field_paths', json_encode([
        'custom:'.$customField->id => 'associatedPerson.viaLogin',
    ]));

    $extraFields = $adapter->extraFields();

    expect($adapter->supportsAdminDefinedExtras())->toBeTrue();
    expect($extraFields['custom:'.$customField->id]['admin_defined'])->toBeTrue();
    expect($extraFields)->toHaveKey('sophos_health');
    expect($extraFields)->toHaveKey('sophos_tamper_protection');
});

test('follows next key across pages', function () {
    $adapter = configuredAdapter();
    fakeSophos([
        [endpoint(id: 'ep-1', serial: 'SERIAL-1'), endpoint(id: 'ep-2', serial: 'SERIAL-2')],
        [endpoint(id: 'ep-3', serial: 'SERIAL-3')],
    ]);

    $records = iterator_to_array($adapter->pull(), false);

    expect($records)->toHaveCount(3);
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), DATA_HOST.'/endpoint/v1/endpoints')
        && str_contains($request->url(), 'pageFromKey=page-2'));
});

test('sends bearer and tenant header to the discovered data host', function () {
    $adapter = configuredAdapter();
    fakeSophos([[endpoint(id: 'ep-1', serial: 'SERIAL-1')]]);

    iterator_to_array($adapter->pull(), false);

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), DATA_HOST.'/endpoint/v1/endpoints')
        && $request->hasHeader('Authorization', 'Bearer stub-bearer')
        && $request->hasHeader('X-Tenant-ID', TENANT_ID)
        && str_contains($request->url(), 'view=full'));
});

test('refuses a data host outside sophos', function () {
    $adapter = configuredAdapter();
    Http::fake([
        'https://id.sophos.com/*' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
        'https://api.central.sophos.com/whoami/v1' => Http::response([
            'id' => TENANT_ID,
            'idType' => 'tenant',
            'apiHosts' => ['global' => 'https://api.central.sophos.com', 'dataRegion' => 'https://evil.example.com'],
        ]),
        '*' => Http::response([], 500),
    ]);

    try {
        iterator_to_array($adapter->pull(), false);
        $this->fail('Expected the pull to refuse a non-Sophos data host.');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toContain('unexpected tenant id or data host');
    }

    Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'evil.example.com'));
});

test('refuses partner level credentials', function () {
    $adapter = configuredAdapter();
    Http::fake([
        'https://id.sophos.com/*' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
        'https://api.central.sophos.com/whoami/v1' => Http::response([
            'id' => 'partner-1',
            'idType' => 'partner',
            'apiHosts' => ['global' => 'https://api.central.sophos.com'],
        ]),
    ]);

    iterator_to_array($adapter->pull(), false);
})->throws(RuntimeException::class, 'partner-level');

test('endpoint without a serial falls back to the endpoint id', function () {
    $adapter = configuredAdapter();
    fakeSophos([[endpoint(id: 'ep-no-serial', serial: null, hostname: 'no-serial-box')]]);

    $records = iterator_to_array($adapter->pull(), false);

    expect($records)->toHaveCount(1);
    expect($records[0]->sourceId)->toBe('ep-no-serial');
    expect($records[0]->hardwareSerial)->toBeNull();
});

test('duplicate serials keep the most recently seen endpoint', function () {
    $adapter = configuredAdapter();
    fakeSophos([
        [
            endpoint(id: 'ep-old', serial: 'SAME-SERIAL', hostname: 'old-owner-mbp', lastSeen: '2025-03-27T10:00:00.000Z'),
            endpoint(id: 'ep-new', serial: 'SAME-SERIAL', hostname: 'new-owner-mbp', lastSeen: '2026-09-23T10:00:00.000Z'),
        ],
    ]);

    $records = iterator_to_array($adapter->pull(), false);

    expect($records)->toHaveCount(1);
    expect($records[0]->hostname)->toBe('new-owner-mbp');
    expect($records[0]->extra['sophos_endpoint_id'])->toBe('ep-new');
});

test('newest record is chosen by date not by text', function () {
    // As text, "12:00+02:00" sorts after "11:00Z", but as a moment in
    // time it is 10:00 UTC, an hour earlier. A record with no timestamp
    // counts as the oldest.
    $adapter = configuredAdapter();
    fakeSophos([
        [
            endpoint(id: 'ep-offset', serial: 'SAME-SERIAL', hostname: 'earlier', lastSeen: '2026-09-23T12:00:00+02:00'),
            endpoint(id: 'ep-utc', serial: 'SAME-SERIAL', hostname: 'later', lastSeen: '2026-09-23T11:00:00.000Z'),
            endpoint(id: 'ep-none', serial: 'SAME-SERIAL', hostname: 'never-seen', lastSeen: ''),
        ],
    ]);

    $records = iterator_to_array($adapter->pull(), false);

    expect($records)->toHaveCount(1);
    expect($records[0]->hostname)->toBe('later');
});

test('os name and version are split per platform', function () {
    $adapter = configuredAdapter(endpointTypes: ['computer', 'server']);
    fakeSophos([
        [
            array_merge(endpoint(id: 'ep-mac', serial: 'MAC-1'),
                ['os' => ['platform' => 'macOS', 'name' => 'macOS Sonoma 14', 'majorVersion' => 14, 'minorVersion' => 6]]),
            array_merge(endpoint(id: 'ep-ubuntu', serial: 'LNX-1', type: 'server'),
                ['os' => ['platform' => 'linux', 'name' => 'Ubuntu 24.04.3 LTS', 'majorVersion' => 24, 'minorVersion' => 4]]),
            array_merge(endpoint(id: 'ep-ubuntu-bare', serial: 'LNX-2', type: 'server'),
                ['os' => ['platform' => 'linux', 'name' => 'Ubuntu 22.04.2 LTS']]),
            array_merge(endpoint(id: 'ep-win', serial: 'WIN-1'),
                ['os' => ['platform' => 'windows', 'name' => 'Windows 11 Pro ', 'majorVersion' => 11, 'minorVersion' => 0, 'build' => 26100]]),
        ],
    ]);

    $byId = collect(iterator_to_array($adapter->pull(), false))->keyBy('sourceId');

    // macOS: the numbers are more precise than the name.
    expect([$byId['MAC-1']->os, $byId['MAC-1']->osVersion])->toBe(['macOS Sonoma', '14.6']);
    // Linux: the numbers drop Ubuntu's leading zero, so the name wins.
    expect([$byId['LNX-1']->os, $byId['LNX-1']->osVersion])->toBe(['Ubuntu LTS', '24.04.3']);
    expect([$byId['LNX-2']->os, $byId['LNX-2']->osVersion])->toBe(['Ubuntu LTS', '22.04.2']);
    // Windows: the 11 is part of the product name; the numbers carry the build.
    expect([$byId['WIN-1']->os, $byId['WIN-1']->osVersion])->toBe(['Windows 11 Pro', '11.0.26100']);
});

test('pulls computers only by default', function () {
    $adapter = configuredAdapter();
    fakeSophos([
        [
            endpoint(id: 'ep-mac', serial: 'MAC-1'),
            endpoint(id: 'ep-srv', serial: 'SRV-1', type: 'server', platform: 'linux', osName: 'Ubuntu 24.04.3 LTS'),
        ],
    ]);

    $records = iterator_to_array($adapter->pull(), false);

    expect(array_map(fn ($r) => $r->sourceId, $records))->toBe(['MAC-1']);
});

test('type selection and cloud skip filter endpoints', function () {
    $adapter = configuredAdapter(endpointTypes: ['computer', 'server'], skipCloud: true);
    fakeSophos([
        [
            endpoint(id: 'ep-mac', serial: 'MAC-1'),
            endpoint(id: 'ep-laptop', serial: 'LNX-LAPTOP', type: 'server', platform: 'linux', osName: 'Ubuntu 25.10'),
            endpoint(id: 'ep-aws', serial: 'EC2-1', type: 'server', platform: 'linux', osName: 'Ubuntu 24.04.3 LTS')
            + ['cloud' => ['provider' => 'aws', 'instanceId' => 'i-0123']],
        ],
    ]);

    $records = iterator_to_array($adapter->pull(), false);

    expect(array_map(fn ($r) => $r->sourceId, $records))->toEqualCanonicalizing(['MAC-1', 'LNX-LAPTOP']);
    $linux = collect($records)->firstWhere('sourceId', 'LNX-LAPTOP');
    expect($linux->hardwareModel)->toBe('Linux server (model unknown)');
});

test('adopts an existing asset by serial when the toggle is on', function () {
    $adapter = configuredAdapter();
    $instance = SyncAdapterInstance::where('slug', 'sophos_central')->firstOrFail();
    SyncAdapterConfig::put($instance->id, 'adopt_by_serial', '1');
    $existing = Asset::factory()->create(['serial' => 'ADOPT-ME-001', 'name' => 'pre-existing']);

    fakeSophos([[endpoint(id: 'ep-1', serial: 'ADOPT-ME-001', hostname: 'sophos-sees-it')]]);

    foreach ($adapter->pull() as $record) {
        SyncAdapter::syncFromRecord($record);
    }

    $this->assertDatabaseCount('assets', 1);
    $this->assertDatabaseHas('asset_external_sources', [
        'asset_id' => $existing->id,
        'source' => 'sophos_central',
        'external_id' => 'ADOPT-ME-001',
    ]);
});

test('model mapping on skip keeps an adopted assets real model', function () {
    // The setup for when another adapter already supplies real models:
    // adopt by serial, with the model mapping on skip. The adopted asset
    // keeps its model, and a device only Sophos sees still comes in with
    // the placeholder.
    $adapter = configuredAdapter();
    $instance = SyncAdapterInstance::where('slug', 'sophos_central')->firstOrFail();
    SyncAdapterConfig::put($instance->id, 'adopt_by_serial', '1');
    SyncAdapterConfig::put($instance->id, 'mapping.model', 'skip');
    $existing = Asset::factory()->create(['serial' => 'ADOPT-ME-001']);
    $realModelId = $existing->model_id;

    fakeSophos([
        [
            endpoint(id: 'ep-1', serial: 'ADOPT-ME-001'),
            endpoint(id: 'ep-2', serial: 'SOPHOS-ONLY-1'),
        ],
    ]);

    foreach ($adapter->pull() as $record) {
        SyncAdapter::syncFromRecord($record);
    }

    expect($existing->fresh()->model_id)->toBe($realModelId);
    $created = Asset::where('serial', 'SOPHOS-ONLY-1')->firstOrFail();
    expect($created->model->name)->toBe('macOS computer (model unknown)');
});

test('a reinstalled endpoint stays on the same asset', function () {
    // Sophos gives a reinstall a new endpoint id. Keying on the serial
    // keeps the machine on the asset the first sync created.
    $adapter = configuredAdapter();

    // Two separate pulls: each page is its own run, so neither carries a nextKey.
    fakeSophos([
        [endpoint(id: 'ep-before', serial: 'REINSTALLED-1', hostname: 'before')],
        [endpoint(id: 'ep-after', serial: 'REINSTALLED-1', hostname: 'after')],
    ], chained: false);
    foreach ($adapter->pull() as $record) {
        SyncAdapter::syncFromRecord($record);
    }
    foreach ($adapter->pull() as $record) {
        SyncAdapter::syncFromRecord($record);
    }

    $this->assertDatabaseCount('assets', 1);
    $this->assertDatabaseCount('asset_external_sources', 1);
    $this->assertDatabaseHas('assets', ['serial' => 'REINSTALLED-1', 'name' => 'after']);
});

test('settings page renders the sophos schema fields', function () {
    $html = $this->actingAs(User::factory()->superuser()->create())
        ->get(route('settings.adapters.index'))
        ->assertOk()
        ->getContent();

    expect($html)->toContain('Sophos Central');
    expect($html)->toMatch('/name="sophos_central_client_id"/');
    expect($html)->toMatch('/name="sophos_central_client_secret"/');
    // The Custom Extras widget renders, since the adapter opts in.
    expect($html)->toContain('sophos_central_field_paths');
});

/**
 * @param  array<int, string>  $endpointTypes
 */
function configuredAdapter(array $endpointTypes = [], bool $skipCloud = false): SophosCentralAdapter
{
    $instance = SyncAdapterInstance::where('slug', 'sophos_central')->firstOrFail();
    SyncAdapterConfig::put($instance->id, 'client_id', 'stub-client');
    SyncAdapterConfig::put($instance->id, 'client_secret', Crypt::encrypt('fake-secret'));
    if ($endpointTypes !== []) {
        SyncAdapterConfig::put($instance->id, 'endpoint_types', json_encode($endpointTypes));
    }
    if ($skipCloud) {
        SyncAdapterConfig::put($instance->id, 'skip_cloud_instances', '1');
    }

    return new SophosCentralAdapter($instance->fresh());
}

/**
 * Fake the token, whoami and endpoint calls. Each element of $pages is
 * one page of endpoints. Chained pages carry a nextKey to the next one
 * (one pull, several pages); unchained pages each answer a separate pull.
 *
 * @param  array<int, array<int, array<string, mixed>>>  $pages
 */
function fakeSophos(array $pages, bool $chained = true): void
{
    $sequence = Http::sequence();
    foreach ($pages as $i => $items) {
        $isLast = ! $chained || $i === array_key_last($pages);
        $sequence->push([
            'items' => $items,
            'pages' => array_filter([
                'fromKey' => ($i === 0 || ! $chained) ? null : 'page-'.($i + 1),
                'nextKey' => $isLast ? null : 'page-'.($i + 2),
                'size' => count($items),
                'maxSize' => 500,
            ], fn ($value) => $value !== null),
        ]);
    }

    Http::fake([
        'https://id.sophos.com/*' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
        'https://api.central.sophos.com/whoami/v1' => Http::response([
            'id' => TENANT_ID,
            'idType' => 'tenant',
            'apiHosts' => ['global' => 'https://api.central.sophos.com', 'dataRegion' => DATA_HOST],
        ]),
        DATA_HOST.'/endpoint/v1/endpoints*' => $sequence,
    ]);
}

/**
 * @return array<string, mixed>
 */
function endpoint(
    string $id,
    ?string $serial,
    string $hostname = 'host',
    string $type = 'computer',
    string $platform = 'macOS',
    string $osName = 'macOS Tahoe 26.6',
    string $lastSeen = '2026-09-23T10:00:00.000Z',
): array {
    return array_filter([
        'id' => $id,
        'type' => $type,
        'hostname' => $hostname,
        'serialNumber' => $serial,
        'os' => ['isServer' => $type === 'server', 'platform' => $platform, 'name' => $osName, 'majorVersion' => 26, 'minorVersion' => 6],
        'lastSeenAt' => $lastSeen,
    ], fn ($value) => $value !== null);
}
