<?php

namespace App\SyncAdapters\SotiMobiControl;

use App\Models\Asset;
use App\SyncAdapters\HostInventoryRecord;
use App\SyncAdapters\PushableSyncAdapter;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * SOTI MobiControl sync adapter. Pulls managed-device inventory from a
 * MobiControl tenant and normalizes it into HostInventoryRecord objects.
 * Also pushes Snipe-IT's asset_tag back to the vendor as a named custom
 * attribute on the device.
 *
 * Auth: OAuth 2.0 Resource Owner Password Credentials grant. See
 * SotiMobiControlClient for the setup walkthrough and the four
 * credential fields the operator has to collect.
 *
 * Serial resolution: MobiControl's device schema has two parallel
 * serial fields depending on platform family. Android+ / WindowsCE
 * / Windows Desktop report under `HardwareSerialNumber`, Apple
 * iOS / macOS report under `ManufacturerSerialNumber`. The normalizer
 * walks both with a fallback cascade so admins see a serial on every
 * device regardless of platform mix.
 *
 * Push: SOTI does not expose a first-class per-device `asset_tag`
 * field. Instead, every device carries a `CustomAttributes` array of
 * tenant-defined named slots, and the push path writes Snipe-IT's
 * asset_tag into one of those slots. The operator creates a custom
 * attribute (e.g. `SnipeAssetTag`) in the SOTI tenant's attribute
 * schema and pastes the attribute name into the adapter settings.
 * See the `push_custom_attribute` schema field and the `dispatchPush`
 * implementation.
 *
 * Group scoping: SOTI's device groups are a hierarchical tree that
 * admins use for per-business-unit segregation. Exposed as the vendor
 * group dimension so each group maps to a Snipe-IT company via the
 * group-mapping UI.
 *
 * SOTI API docs: https://soti.net/mc/help/v15.2/en/adminutility/tools/restapi.html
 */
class SotiMobiControlAdapter extends PushableSyncAdapter
{
    public static function typeLabel(): string
    {
        return 'SOTI MobiControl';
    }

    public static function typeSlug(): string
    {
        return 'soti_mobicontrol';
    }

    public static function docsUrl(): ?string
    {
        return 'https://soti.net/mc/help/v15.2/en/adminutility/tools/restapi.html';
    }

    public function baseUrlPlaceholder(): ?string
    {
        return 'https://your-tenant.mobicontrolcloud.com';
    }

    public function settingsSchema(): array
    {
        return [
            [
                'key' => 'client_id',
                'label' => trans('admin/settings/sync_adapters.label_client_id'),
                'help' => trans('admin/settings/sync_adapters.soti_mobicontrol_client_id_help'),
            ],
            [
                'key' => 'client_secret',
                'label' => trans('admin/settings/sync_adapters.label_client_secret'),
                'secret' => true,
                'help' => trans('admin/settings/sync_adapters.soti_mobicontrol_client_secret_help'),
            ],
            [
                'key' => 'service_account_username',
                'label' => trans('admin/settings/sync_adapters.soti_mobicontrol_label_service_account_username'),
                'help' => trans('admin/settings/sync_adapters.soti_mobicontrol_service_account_username_help'),
            ],
            [
                'key' => 'service_account_password',
                'label' => trans('admin/settings/sync_adapters.soti_mobicontrol_label_service_account_password'),
                'secret' => true,
                'help' => trans('admin/settings/sync_adapters.soti_mobicontrol_service_account_password_help'),
            ],
            [
                'key' => 'push_custom_attribute',
                'label' => trans('admin/settings/sync_adapters.soti_mobicontrol_label_push_custom_attribute'),
                'required' => false,
                'help' => trans('admin/settings/sync_adapters.soti_mobicontrol_push_custom_attribute_help'),
            ],
        ];
    }

    public function extraFields(): array
    {
        return [
            'soti_mobicontrol_device_id' => ['label_key' => 'admin/settings/sync_adapters.extra_device_id'],
            'soti_mobicontrol_platform' => ['label_key' => 'admin/settings/sync_adapters.extra_device_type'],
            'soti_mobicontrol_enrolled_at' => ['label_key' => 'admin/settings/sync_adapters.extra_last_enrolled'],
            'soti_mobicontrol_imei_meid_esn' => ['label_key' => 'admin/settings/sync_adapters.soti_mobicontrol_extra_imei_meid_esn'],
            'soti_mobicontrol_bluetooth_mac' => ['label_key' => 'admin/settings/sync_adapters.extra_bluetooth_mac'],
            'soti_mobicontrol_cellular_carrier' => ['label_key' => 'admin/settings/sync_adapters.soti_mobicontrol_extra_cellular_carrier'],
            'soti_mobicontrol_battery' => ['label_key' => 'admin/settings/sync_adapters.extra_battery'],
            'soti_mobicontrol_compliance_status' => ['label_key' => 'admin/settings/sync_adapters.soti_mobicontrol_extra_compliance_status'],
            'soti_mobicontrol_group_path' => ['label_key' => 'admin/settings/sync_adapters.soti_mobicontrol_extra_group_path'],
        ];
    }

    public function supportsGroupScoping(): bool
    {
        return true;
    }

    public function vendorGroupLabel(): string
    {
        return trans('admin/settings/sync_adapters.soti_mobicontrol_vendor_group_device_group');
    }

    public function fetchGroups(): array
    {
        try {
            $groups = $this->buildClient()->deviceGroups();
        } catch (\Throwable $e) {
            Log::channel('sync-adapters')->warning(
                $this->name().': failed to fetch SOTI MobiControl device groups: '.$e->getMessage()
            );

            return [];
        }

        return array_map(
            fn (array $g): array => ['id' => $g['id'], 'label' => $g['name']],
            $groups,
        );
    }

    public function pull(): iterable
    {
        $client = $this->buildClient();

        foreach ($client->devices() as $device) {
            yield $this->normalize($device);
        }
    }

    private function buildClient(): SotiMobiControlClient
    {
        return new SotiMobiControlClient(
            baseUrl: $this->url(),
            clientId: (string) $this->credentialOrNull('client_id'),
            clientSecret: (string) $this->credentialOrNull('client_secret'),
            username: (string) $this->credentialOrNull('service_account_username'),
            password: (string) $this->credentialOrNull('service_account_password'),
        );
    }

    /**
     * Convert one SOTI device payload into the normalized record shape.
     * DeviceId is the stable per-record vendor key, everything else is
     * derived from the nested payload.
     *
     * @param  array<string, mixed>  $device
     */
    private function normalize(array $device): HostInventoryRecord
    {
        $deviceId = (string) Arr::get($device, 'DeviceId');
        $groupPath = Arr::get($device, 'DeviceGroupPath') ?? Arr::get($device, 'Path');

        return new HostInventoryRecord(
            sourceKey: $this->name(),
            sourceId: $deviceId,
            hostname: Arr::get($device, 'DeviceName') ?? Arr::get($device, 'HostName'),
            hardwareSerial: self::extractSerial($device),
            hardwareModel: self::stringOrNull(Arr::get($device, 'Model')),
            manufacturer: self::stringOrNull(Arr::get($device, 'Manufacturer')),
            primaryMac: self::stringOrNull(Arr::get($device, 'MACAddress')),
            primaryIp: null,
            os: self::stringOrNull(Arr::get($device, 'Platform')),
            osVersion: self::stringOrNull(Arr::get($device, 'OSVersion')),
            lastSeen: $this->parseTimestamp(Arr::get($device, 'LastCheckInTime')),
            assignedUserName: self::stringOrNull(Arr::get($device, 'EnrolledUserName') ?? Arr::get($device, 'UserName')),
            vendorGroupId: is_string($groupPath) && $groupPath !== '' ? $groupPath : null,
            extra: [
                'soti_mobicontrol_device_id' => $deviceId,
                'soti_mobicontrol_platform' => Arr::get($device, 'Platform'),
                'soti_mobicontrol_enrolled_at' => $this->parseTimestamp(Arr::get($device, 'EnrollmentTime'))?->toIso8601String(),
                'soti_mobicontrol_imei_meid_esn' => Arr::get($device, 'IMEI_MEID_ESN'),
                'soti_mobicontrol_bluetooth_mac' => Arr::get($device, 'BluetoothMACAddress'),
                'soti_mobicontrol_cellular_carrier' => Arr::get($device, 'CellularCarrier'),
                'soti_mobicontrol_battery' => Arr::get($device, 'BatteryStatus'),
                'soti_mobicontrol_compliance_status' => Arr::get($device, 'ComplianceStatus'),
                'soti_mobicontrol_group_path' => $groupPath,
            ],
        );
    }

    /**
     * Serial-number cascade. SOTI reports Apple devices under
     * `ManufacturerSerialNumber` and everything else under
     * `HardwareSerialNumber`. Try both, then fall back to a bare
     * `SerialNumber` for the odd platform that uses neither.
     *
     * @param  array<string, mixed>  $device
     */
    private static function extractSerial(array $device): ?string
    {
        $candidates = [
            Arr::get($device, 'ManufacturerSerialNumber'),
            Arr::get($device, 'HardwareSerialNumber'),
            Arr::get($device, 'SerialNumber'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    private static function stringOrNull(mixed $value): ?string
    {
        return (is_string($value) && $value !== '') ? $value : null;
    }

    private function parseTimestamp(mixed $value): ?Carbon
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            Log::channel('sync-adapters')->warning(
                $this->name().': skipped unparseable SOTI timestamp ('.var_export($value, true).'): '.$e->getMessage()
            );

            return null;
        }
    }

    private function credentialOrNull(string $key): ?string
    {
        try {
            $value = $this->credential($key);
        } catch (\Throwable) {
            return null;
        }

        return $value === '' ? null : $value;
    }

    /**
     * Push is only enabled once the operator names a custom attribute to
     * write into. Without that setting we have nowhere to put the value
     * and the Snipe-IT UI would offer a no-op toggle.
     */
    public function canPush(): bool
    {
        $attribute = $this->credentialOrNull('push_custom_attribute');

        return $attribute !== null && $attribute !== '';
    }

    public function notesFieldTarget(): ?string
    {
        return null;
    }

    /**
     * Snipe-IT asset_tag flows to the SOTI custom attribute the admin
     * named in settings. The attribute must already exist in the SOTI
     * tenant's attribute schema.
     *
     * @param  array<int, string>  $changedFields
     */
    public function push(Asset $asset, array $changedFields = []): bool
    {
        return $this->pushViaSinglePayload($asset, $changedFields);
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<int, string>}
     */
    protected function buildPushPayload(Asset $asset): array
    {
        $payload = [];
        $pushed = [];

        if (in_array('asset_tag', $this->pushDirectedFields(), true)) {
            $value = $this->assetValueForSourceField($asset, 'asset_tag');
            if (is_string($value) && $value !== '') {
                $payload['asset_tag'] = $value;
                $pushed[] = 'asset_tag';
            }
        }

        return [$payload, $pushed];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function dispatchPush(\App\Models\AssetExternalSource $externalSource, array $payload): void
    {
        $attribute = (string) $this->credentialOrNull('push_custom_attribute');
        if ($attribute === '') {
            return;
        }

        $value = $payload['asset_tag'] ?? null;
        if (! is_string($value) || $value === '') {
            return;
        }

        $this->buildClient()->updateDeviceCustomAttribute(
            (string) $externalSource->external_id,
            $attribute,
            $value,
        );
    }
}
