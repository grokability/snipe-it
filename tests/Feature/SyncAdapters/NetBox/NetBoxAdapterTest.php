<?php

namespace Tests\Feature\SyncAdapters\NetBox;

use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\NetBox\NetBoxAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NetBoxAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->rtd()->create();
    }

    public function test_pull_normalizes_devices_into_host_inventory_records()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/devices/*' => Http::response($this->devicesListResponse([
                $this->device(id: 1, name: 'rack-sw-01', serial: 'NXS-0001', site_id: 11, site_name: 'DC1'),
                $this->device(id: 2, name: 'rack-sw-02', serial: 'NXS-0002', site_id: 11, site_name: 'DC1'),
            ])),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseCount('asset_external_sources', 2);
        $this->assertDatabaseHas('asset_external_sources', ['source' => 'netbox', 'external_id' => '1']);
        $this->assertDatabaseHas('assets', ['name' => 'rack-sw-01', 'serial' => 'NXS-0001']);
        $this->assertDatabaseHas('assets', ['name' => 'rack-sw-02', 'serial' => 'NXS-0002']);
    }

    public function test_devices_endpoint_is_called_with_token_header_and_offset_pagination()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/devices/*' => Http::response($this->devicesListResponse([
                $this->device(id: 1, name: 'sw-01', serial: 'S1'),
            ])),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/dcim/devices/')) {
                return false;
            }
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->hasHeader('Authorization', 'Token fake-netbox-token')
                && array_key_exists('limit', $query)
                && array_key_exists('offset', $query);
        });
    }

    public function test_short_page_terminates_pagination()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/devices/*' => Http::sequence()
                ->push($this->devicesListResponse($this->devices(count: 1, startId: 1), next: null)),
        ]);

        iterator_to_array($adapter->pull());

        // Expect exactly one devices call because the response is a short page.
        Http::assertSentCount(1);
    }

    public function test_primary_ip4_is_stripped_of_cidr_suffix()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/devices/*' => Http::response($this->devicesListResponse([
                $this->device(id: 1, name: 'r1', serial: 'S', ip: '192.0.2.10/24'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('192.0.2.10', $records[0]->primaryIp);
    }

    public function test_hardware_model_and_manufacturer_are_resolved_from_device_type()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/devices/*' => Http::response($this->devicesListResponse([
                $this->device(id: 1, name: 'r1', serial: 'S'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('PowerEdge R640', $records[0]->hardwareModel);
        $this->assertSame('Dell', $records[0]->manufacturer);
    }

    public function test_site_is_exposed_as_vendor_group_id_on_the_record()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/devices/*' => Http::response($this->devicesListResponse([
                $this->device(id: 1, name: 'r1', serial: 'S', site_id: 42, site_name: 'HQ'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('42', $records[0]->vendorGroupId);
        $this->assertSame('HQ', $records[0]->extra['netbox_site']);
    }

    public function test_fetch_groups_lists_sites_as_vendor_groups()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/api/dcim/sites/*' => Http::response([
                'count' => 2,
                'next' => null,
                'previous' => null,
                'results' => [
                    ['id' => 11, 'name' => 'DC1'],
                    ['id' => 12, 'name' => 'DC2'],
                ],
            ]),
        ]);

        $groups = $adapter->fetchGroups();

        $this->assertSame([
            ['id' => '11', 'label' => 'DC1'],
            ['id' => '12', 'label' => 'DC2'],
        ], $groups);
    }

    public function test_push_patches_asset_tag_to_device_endpoint()
    {
        $instance = SyncAdapterInstance::where('slug', 'netbox')->firstOrFail();
        $this->seedCredentials($instance);
        SyncAdapterConfig::put($instance->id, 'direction.asset_tag', 'push');

        $adapter = new NetBoxAdapter($instance->fresh());

        $asset = \App\Models\Asset::factory()->create([
            'asset_tag' => 'SNIPE-9001',
            'serial' => 'ABC123',
        ]);
        \App\Models\AssetExternalSource::query()->create([
            'asset_id' => $asset->id,
            'source' => 'netbox',
            'external_id' => '77',
            'company_id' => null,
        ]);

        Http::fake([
            '*/api/dcim/devices/77/*' => Http::response(['id' => 77, 'asset_tag' => 'SNIPE-9001']),
        ]);

        $this->assertTrue($adapter->push($asset, ['asset_tag']));

        Http::assertSent(function ($request) {
            if ($request->method() !== 'PATCH' || ! str_contains($request->url(), '/api/dcim/devices/77/')) {
                return false;
            }
            $body = json_decode($request->body(), true);

            return ($body['asset_tag'] ?? null) === 'SNIPE-9001'
                && $request->hasHeader('Authorization', 'Token fake-netbox-token');
        });
    }

    private function configuredAdapter(): NetBoxAdapter
    {
        $instance = SyncAdapterInstance::where('slug', 'netbox')->firstOrFail();
        $this->seedCredentials($instance);

        return new NetBoxAdapter($instance->fresh());
    }

    private function seedCredentials(SyncAdapterInstance $instance): void
    {
        SyncAdapterConfig::put($instance->id, 'url', 'https://netbox.example.com');
        SyncAdapterConfig::put($instance->id, 'api_token', Crypt::encrypt('fake-netbox-token'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $devices
     * @return array<string, mixed>
     */
    private function devicesListResponse(array $devices, ?string $next = null): array
    {
        return [
            'count' => count($devices),
            'next' => $next,
            'previous' => null,
            'results' => $devices,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function devices(int $count, int $startId = 1): array
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $this->device(id: $startId + $i, name: 'sw-'.($startId + $i), serial: 'S'.($startId + $i));
        }

        return $out;
    }

    /**
     * NetBox v4 /api/dcim/devices/ row shape, trimmed to the fields the
     * adapter reads plus a few neighbors for realism.
     *
     * @return array<string, mixed>
     */
    private function device(
        int $id,
        string $name,
        ?string $serial = null,
        ?string $ip = '10.0.0.1/24',
        ?string $mac = '00:11:22:33:44:55',
        int $site_id = 11,
        string $site_name = 'DC1',
    ): array {
        return [
            'id' => $id,
            'url' => "https://netbox.example.com/api/dcim/devices/{$id}/",
            'display' => $name,
            'name' => $name,
            'device_type' => [
                'id' => 1,
                'manufacturer' => ['id' => 1, 'name' => 'Dell', 'slug' => 'dell'],
                'model' => 'PowerEdge R640',
                'slug' => 'poweredge-r640',
                'display' => 'Dell PowerEdge R640',
            ],
            'role' => ['id' => 1, 'name' => 'Server', 'slug' => 'server'],
            'platform' => ['id' => 1, 'name' => 'Ubuntu 22.04', 'slug' => 'ubuntu-22-04'],
            'serial' => $serial,
            'asset_tag' => null,
            'site' => ['id' => $site_id, 'name' => $site_name, 'slug' => strtolower($site_name)],
            'location' => null,
            'rack' => ['id' => 5, 'name' => 'A1', 'slug' => 'a1'],
            'position' => 10,
            'status' => ['value' => 'active', 'label' => 'Active'],
            'primary_ip4' => $ip ? ['id' => 1, 'address' => $ip] : null,
            'primary_ip6' => null,
            'primary_mac_address' => $mac ? ['id' => 1, 'mac_address' => $mac] : null,
            'created' => '2026-01-01T00:00:00Z',
            'last_updated' => '2026-11-01T12:00:00Z',
        ];
    }
}
