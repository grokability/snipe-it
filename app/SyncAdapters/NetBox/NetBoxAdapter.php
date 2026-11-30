<?php

namespace App\SyncAdapters\NetBox;

use App\Models\Asset;
use App\SyncAdapters\HostInventoryRecord;
use App\SyncAdapters\PushableSyncAdapter;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * NetBox v4 sync adapter. Pulls managed-device inventory from a
 * NetBox tenant and normalizes it into HostInventoryRecord objects.
 * Also pushes Snipe-IT's asset_tag back to the vendor as the native
 * `asset_tag` field on the device (NetBox exposes asset_tag as a
 * first-class per-device string, so the mapping is one-to-one).
 *
 * Scope v1:
 *   Devices only (/api/dcim/devices/). Virtual machines
 *   (/api/virtualization/virtual-machines/) are a plausible follow-up
 *   but a sibling resource with a separate schema, so they would get
 *   their own adapter instance OR a second pull path behind a toggle.
 *
 * Auth: Personal API Token, see NetBoxClient for details.
 *
 * Group scoping: NetBox's `site` is the physical-location org dimension
 * that admins most commonly use for per-location segregation. Exposed
 * as a vendor group so admins can route each site's devices into the
 * matching Snipe-IT company via the group-mapping UI.
 *
 * NetBox API docs: https://netboxlabs.com/docs/netbox/features/api-integration/
 */
class NetBoxAdapter extends PushableSyncAdapter
{
    public static function typeLabel(): string
    {
        return 'NetBox';
    }

    public static function typeSlug(): string
    {
        return 'netbox';
    }

    public static function docsUrl(): ?string
    {
        return 'https://netboxlabs.com/docs/netbox/features/api-integration/';
    }

    public function baseUrlPlaceholder(): ?string
    {
        return 'https://netbox.example.com';
    }

    public function settingsSchema(): array
    {
        return [
            [
                'key' => 'api_token',
                'label' => trans('admin/settings/sync_adapters.netbox_label_api_token'),
                'secret' => true,
                'help' => trans('admin/settings/sync_adapters.netbox_api_token_help'),
            ],
        ];
    }

    public function extraFields(): array
    {
        return [
            'netbox_device_id' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_device_id'],
            'netbox_url' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_url'],
            'netbox_role' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_role'],
            'netbox_platform' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_platform'],
            'netbox_status' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_status'],
            'netbox_rack' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_rack'],
            'netbox_site' => ['label_key' => 'admin/settings/sync_adapters.netbox_extra_site'],
        ];
    }

    public function supportsGroupScoping(): bool
    {
        return true;
    }

    public function vendorGroupLabel(): string
    {
        return trans('admin/settings/sync_adapters.netbox_vendor_group_site');
    }

    public function fetchGroups(): array
    {
        try {
            $sites = $this->buildClient()->sites();
        } catch (\Throwable $e) {
            Log::channel('sync-adapters')->warning(
                $this->name().': failed to fetch NetBox sites: '.$e->getMessage()
            );

            return [];
        }

        return array_map(
            fn (array $site): array => ['id' => (string) $site['id'], 'label' => $site['name']],
            $sites,
        );
    }

    public function pull(): iterable
    {
        $client = $this->buildClient();

        foreach ($client->devices() as $device) {
            yield $this->normalize($device);
        }
    }

    private function buildClient(): NetBoxClient
    {
        return new NetBoxClient(
            baseUrl: $this->url(),
            apiToken: (string) $this->credentialOrNull('api_token'),
        );
    }

    /**
     * Convert one NetBox device into the normalized record shape. The
     * device.id is the stable per-record vendor key, everything else is
     * derived from the nested payload.
     *
     * @param  array<string, mixed>  $device
     */
    private function normalize(array $device): HostInventoryRecord
    {
        $deviceId = (string) Arr::get($device, 'id');

        return new HostInventoryRecord(
            sourceKey: $this->name(),
            sourceId: $deviceId,
            hostname: Arr::get($device, 'name'),
            hardwareSerial: self::stringOrNull(Arr::get($device, 'serial')),
            hardwareModel: self::extractHardwareModel($device),
            manufacturer: Arr::get($device, 'device_type.manufacturer.name'),
            primaryMac: self::extractMacAddress($device),
            primaryIp: self::stripCidr(Arr::get($device, 'primary_ip4.address')),
            os: Arr::get($device, 'platform.name'),
            osVersion: null,
            lastSeen: $this->parseTimestamp(Arr::get($device, 'last_updated')),
            assignedUserName: null,
            vendorGroupId: Arr::has($device, 'site.id') ? (string) Arr::get($device, 'site.id') : null,
            extra: [
                'netbox_device_id' => $deviceId,
                'netbox_url' => Arr::get($device, 'url'),
                'netbox_role' => Arr::get($device, 'role.name'),
                'netbox_platform' => Arr::get($device, 'platform.name'),
                'netbox_status' => Arr::get($device, 'status.label') ?? Arr::get($device, 'status.value'),
                'netbox_rack' => Arr::get($device, 'rack.name'),
                'netbox_site' => Arr::get($device, 'site.name'),
            ],
        );
    }

    /**
     * device_type.model is the vendor-visible model string (e.g.
     * "PowerEdge R640"). device_type.display is a prettier label that
     * sometimes includes the manufacturer prefix. Prefer .model for a
     * clean AssetModel.name, fall back to .display, and finally to
     * .slug for the rare records with no populated model string.
     *
     * @param  array<string, mixed>  $device
     */
    private static function extractHardwareModel(array $device): ?string
    {
        $candidates = [
            Arr::get($device, 'device_type.model'),
            Arr::get($device, 'device_type.display'),
            Arr::get($device, 'device_type.slug'),
        ];

        foreach ($candidates as $value) {
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return null;
    }

    /**
     * NetBox 4.2+ added primary_mac_address as a nested object on the
     * device response. Older 4.x versions exposed the MAC only via
     * /api/dcim/interfaces/?device_id=X which would cost an extra call
     * per device. We only read the embedded field and return null on
     * versions / configurations that don't populate it. Admins who need
     * MAC on older NetBox should upgrade to 4.2+.
     *
     * @param  array<string, mixed>  $device
     */
    private static function extractMacAddress(array $device): ?string
    {
        return self::stringOrNull(Arr::get($device, 'primary_mac_address.mac_address'));
    }

    /**
     * NetBox returns IP addresses with a CIDR suffix (e.g. "10.0.0.1/24")
     * because an IP in NetBox is always attached to a prefix. Snipe-IT's
     * primary_ip column stores the bare address.
     */
    private static function stripCidr(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        $slash = strpos($value, '/');

        return $slash === false ? $value : substr($value, 0, $slash);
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
                $this->name().': skipped unparseable NetBox timestamp ('.var_export($value, true).'): '.$e->getMessage()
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
     * NetBox's device.asset_tag is a first-class writable string field
     * documented as "A unique tag used to identify this device". That
     * maps cleanly to Snipe-IT's asset_tag. canPush is always true for
     * a configured instance since the write capability is tied to the
     * Personal API Token's permissions (gated at auth time rather than
     * per-request).
     */
    public function canPush(): bool
    {
        return true;
    }

    /**
     * NetBox devices expose a `comments` markdown field that would be a
     * plausible notes target, but keeping notes unmapped for v1 so
     * admins can configure push-asset_tag without needing to decide
     * about comments rendering at the same time. Revisit if there's
     * user demand for pushing Snipe-IT notes into NetBox comments.
     */
    public function notesFieldTarget(): ?string
    {
        return null;
    }

    /**
     * Snipe-IT asset_tag flows to NetBox's native device.asset_tag.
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
        $this->buildClient()->updateDevice($externalSource->external_id, $payload);
    }
}
