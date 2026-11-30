<?php

namespace Tests\Feature\SyncAdapters\SotiMobiControl;

use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\SotiMobiControl\SotiMobiControlAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SotiMobiControlAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->rtd()->create();
    }

    public function test_pull_exchanges_password_grant_and_normalizes_devices()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response([
                'access_token' => 'fake-soti-access-token',
                'token_type' => 'Bearer',
                'expires_in' => 3600,
            ]),
            '*/MobiControl/api/devices/search*' => Http::response($this->devicesListResponse([
                $this->device(deviceId: 'd-1', name: 'android-01', serial: 'A-0001', platform: 'AndroidPlus'),
                $this->device(deviceId: 'd-2', name: 'ipad-01', serial: 'IP-0001', platform: 'iOS', appleSerial: true),
            ])),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseCount('asset_external_sources', 2);
        $this->assertDatabaseHas('asset_external_sources', ['source' => 'soti_mobicontrol', 'external_id' => 'd-1']);
        $this->assertDatabaseHas('assets', ['name' => 'android-01', 'serial' => 'A-0001']);
        $this->assertDatabaseHas('assets', ['name' => 'ipad-01', 'serial' => 'IP-0001']);
    }

    public function test_devices_endpoint_uses_bearer_token_and_skip_take_pagination()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devices/search*' => Http::response($this->devicesListResponse([
                $this->device(deviceId: 'd-1', name: 'x', serial: 'S'),
            ])),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/MobiControl/api/devices/search')) {
                return false;
            }
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->hasHeader('Authorization', 'Bearer tok')
                && array_key_exists('skip', $query)
                && array_key_exists('take', $query);
        });
    }

    public function test_access_token_is_cached_across_requests_within_a_pull()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devices/search*' => Http::sequence()
                ->push($this->devicesListResponse($this->devices(50)))
                ->push($this->devicesListResponse([$this->device(deviceId: 'tail', name: 't', serial: 'ST')])),
        ]);

        iterator_to_array($adapter->pull());

        $tokenCalls = 0;
        Http::recorded(function ($request) use (&$tokenCalls) {
            if (str_contains($request->url(), '/MobiControl/api/token')) {
                $tokenCalls++;
            }
        });

        $this->assertSame(1, $tokenCalls);
    }

    public function test_serial_cascade_prefers_manufacturer_serial_for_apple_devices()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devices/search*' => Http::response($this->devicesListResponse([
                [
                    'DeviceId' => 'apple-1',
                    'DeviceName' => 'mac-01',
                    'ManufacturerSerialNumber' => 'C02APPLE',
                    'HardwareSerialNumber' => null,
                    'Platform' => 'Mac',
                    'Model' => 'MacBookPro',
                    'Manufacturer' => 'Apple',
                ],
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('C02APPLE', $records[0]->hardwareSerial);
    }

    public function test_serial_cascade_falls_back_to_hardware_serial_for_android()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devices/search*' => Http::response($this->devicesListResponse([
                [
                    'DeviceId' => 'android-1',
                    'DeviceName' => 'pixel-01',
                    'HardwareSerialNumber' => 'ANDROID01',
                    'Platform' => 'AndroidPlus',
                    'Model' => 'Pixel 7',
                    'Manufacturer' => 'Google',
                ],
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('ANDROID01', $records[0]->hardwareSerial);
    }

    public function test_device_group_path_is_exposed_as_vendor_group_id_on_the_record()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devices/search*' => Http::response($this->devicesListResponse([
                $this->device(deviceId: 'd-1', name: 'x', serial: 'S', groupPath: '/Field/East/Service'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('/Field/East/Service', $records[0]->vendorGroupId);
        $this->assertSame('/Field/East/Service', $records[0]->extra['soti_mobicontrol_group_path']);
    }

    public function test_fetch_groups_flattens_device_groups_for_mapping_ui()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devicegroups*' => Http::response([
                ['Path' => '/Field', 'Name' => 'Field'],
                ['Path' => '/Field/East', 'Name' => 'East'],
                ['Path' => '/Office', 'Name' => 'Office'],
            ]),
        ]);

        $groups = $adapter->fetchGroups();

        $this->assertSame([
            ['id' => '/Field', 'label' => 'Field'],
            ['id' => '/Field/East', 'label' => 'East'],
            ['id' => '/Office', 'label' => 'Office'],
        ], $groups);
    }

    public function test_can_push_is_false_until_push_attribute_name_is_set()
    {
        $instance = SyncAdapterInstance::where('slug', 'soti_mobicontrol')->firstOrFail();
        $this->seedCredentials($instance);

        $adapter = new SotiMobiControlAdapter($instance->fresh());
        $this->assertFalse($adapter->canPush());

        SyncAdapterConfig::put($instance->id, 'push_custom_attribute', 'SnipeAssetTag');
        $adapter = new SotiMobiControlAdapter($instance->fresh());
        $this->assertTrue($adapter->canPush());
    }

    public function test_push_writes_asset_tag_to_named_custom_attribute()
    {
        $instance = SyncAdapterInstance::where('slug', 'soti_mobicontrol')->firstOrFail();
        $this->seedCredentials($instance);
        SyncAdapterConfig::put($instance->id, 'push_custom_attribute', 'SnipeAssetTag');
        SyncAdapterConfig::put($instance->id, 'direction.asset_tag', 'push');

        $adapter = new SotiMobiControlAdapter($instance->fresh());

        $asset = \App\Models\Asset::factory()->create([
            'asset_tag' => 'SNIPE-9001',
            'serial' => 'ABC123',
        ]);
        \App\Models\AssetExternalSource::query()->create([
            'asset_id' => $asset->id,
            'source' => 'soti_mobicontrol',
            'external_id' => 'd-push-1',
            'company_id' => null,
        ]);

        Http::fake([
            '*/MobiControl/api/token' => Http::response(['access_token' => 'tok', 'expires_in' => 3600]),
            '*/MobiControl/api/devices/d-push-1/customAttributes/SnipeAssetTag*' => Http::response(['Value' => 'SNIPE-9001']),
        ]);

        $this->assertTrue($adapter->push($asset, ['asset_tag']));

        Http::assertSent(function ($request) {
            if ($request->method() !== 'PUT') {
                return false;
            }
            if (! str_contains($request->url(), '/devices/d-push-1/customAttributes/SnipeAssetTag')) {
                return false;
            }
            $body = json_decode($request->body(), true);

            return ($body['Value'] ?? null) === 'SNIPE-9001'
                && $request->hasHeader('Authorization', 'Bearer tok');
        });
    }

    private function configuredAdapter(): SotiMobiControlAdapter
    {
        $instance = SyncAdapterInstance::where('slug', 'soti_mobicontrol')->firstOrFail();
        $this->seedCredentials($instance);

        return new SotiMobiControlAdapter($instance->fresh());
    }

    private function seedCredentials(SyncAdapterInstance $instance): void
    {
        SyncAdapterConfig::put($instance->id, 'url', 'https://tenant.mobicontrolcloud.com');
        SyncAdapterConfig::put($instance->id, 'client_id', 'fake-client-id');
        SyncAdapterConfig::put($instance->id, 'client_secret', Crypt::encrypt('fake-client-secret'));
        SyncAdapterConfig::put($instance->id, 'service_account_username', 'svc-snipeit');
        SyncAdapterConfig::put($instance->id, 'service_account_password', Crypt::encrypt('svc-password'));
    }

    /**
     * @param  array<int, array<string, mixed>>  $devices
     * @return array<string, mixed>
     */
    private function devicesListResponse(array $devices): array
    {
        return ['Items' => $devices];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function devices(int $count): array
    {
        $out = [];
        for ($i = 0; $i < $count; $i++) {
            $out[] = $this->device(deviceId: 'd-fill-'.$i, name: 'host-'.$i, serial: 'S'.$i);
        }

        return $out;
    }

    /**
     * SOTI device row shape, trimmed to the fields the adapter reads.
     *
     * @return array<string, mixed>
     */
    private function device(
        string $deviceId,
        string $name,
        string $serial,
        string $platform = 'AndroidPlus',
        bool $appleSerial = false,
        ?string $groupPath = '/Default',
    ): array {
        return [
            'DeviceId' => $deviceId,
            'DeviceName' => $name,
            'HostName' => $name.'.example.com',
            'ManufacturerSerialNumber' => $appleSerial ? $serial : null,
            'HardwareSerialNumber' => $appleSerial ? null : $serial,
            'Platform' => $platform,
            'OSVersion' => '14.1.0',
            'Model' => 'Model-X',
            'Manufacturer' => 'VendorX',
            'MACAddress' => '00:11:22:33:44:55',
            'BluetoothMACAddress' => '00:AA:BB:CC:DD:EE',
            'IMEI_MEID_ESN' => '123456789012345',
            'CellularCarrier' => 'Carrier',
            'BatteryStatus' => 85,
            'ComplianceStatus' => true,
            'LastCheckInTime' => '2026-11-01T12:00:00Z',
            'EnrollmentTime' => '2026-01-01T00:00:00Z',
            'DeviceGroupPath' => $groupPath,
        ];
    }
}
