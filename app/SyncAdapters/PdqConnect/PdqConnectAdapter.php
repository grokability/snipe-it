<?php

namespace App\SyncAdapters\PdqConnect;

use App\SyncAdapters\HostInventoryRecord;
use App\SyncAdapters\SyncAdapter;
use Carbon\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;

/**
 * PDQ Connect sync adapter. Pulls managed-device inventory from a
 * PDQ Connect tenant and normalizes it into HostInventoryRecord
 * objects. Read-only for v1. PDQ does not expose an asset_tag-shaped
 * writable field on the device resource (biosAssetTag is read-only
 * and reflects whatever the hardware firmware reported), so there is
 * nothing for a push-back path to write into.
 *
 * Scope: full org by default (/devices). When the admin configures
 * per-group company mappings, the pull narrows to the union of
 * mapped groups via /groups/{id}/devices, since /devices has no
 * filter[groupId] parameter. A device that is in multiple mapped
 * groups appears once per group during the stream and the sync's
 * upsert resolves to the last-processed group's company. Admins
 * who want deterministic assignment should map non-overlapping
 * groups.
 *
 * Auth: Bearer token, see PdqConnectClient for details.
 *
 * PDQ API spec: https://app.pdq.com/api-docs
 */
class PdqConnectAdapter extends SyncAdapter
{
    public static function typeLabel(): string
    {
        return 'PDQ Connect';
    }

    public static function typeSlug(): string
    {
        return 'pdq-connect';
    }

    public static function docsUrl(): ?string
    {
        return 'https://app.pdq.com/api-docs';
    }

    public function baseUrlPlaceholder(): ?string
    {
        return PdqConnectClient::DEFAULT_BASE_URL;
    }

    public function settingsSchema(): array
    {
        return [
            [
                'key' => 'api_token',
                'label' => trans('admin/settings/sync_adapters.label_api_token'),
                'secret' => true,
                'help' => trans('admin/settings/sync_adapters.pdq_connect_api_token_help'),
            ],
        ];
    }

    public function extraFields(): array
    {
        return [
            'pdq_connect_device_id' => ['label_key' => 'admin/settings/sync_adapters.extra_device_id'],
            'pdq_connect_last_user' => ['label_key' => 'admin/settings/sync_adapters.extra_last_user'],
            'pdq_connect_online' => ['label_key' => 'admin/settings/sync_adapters.pdq_connect_extra_online'],
            'pdq_connect_domain' => ['label_key' => 'admin/settings/sync_adapters.extra_domain'],
            'pdq_connect_public_ip' => ['label_key' => 'admin/settings/sync_adapters.pdq_connect_extra_public_ip'],
            'pdq_connect_agent_version' => ['label_key' => 'admin/settings/sync_adapters.extra_agent_version'],
            'pdq_connect_last_boot' => ['label_key' => 'admin/settings/sync_adapters.pdq_connect_extra_last_boot'],
        ];
    }

    public function supportsGroupScoping(): bool
    {
        return true;
    }

    public function vendorGroupLabel(): string
    {
        return trans('admin/settings/sync_adapters.pdq_connect_vendor_group_group');
    }

    public function fetchGroups(): array
    {
        try {
            $groups = $this->buildClient()->groups();
        } catch (\Throwable $e) {
            Log::channel('sync-adapters')->warning(
                $this->name().': failed to fetch PDQ Connect groups: '.$e->getMessage()
            );

            return [];
        }

        return array_map(
            fn (array $group): array => ['id' => $group['id'], 'label' => $group['name']],
            $groups,
        );
    }

    public function pull(): iterable
    {
        $client = $this->buildClient();
        $mappings = $this->groupMappings();

        // No group mappings configured: pull the full org through
        // /devices. When any mappings exist, narrow to the union of
        // mapped groups since /devices has no filter[groupId]
        // parameter and iterating only mapped groups is the one
        // scoping path the API supports. Devices in multiple mapped
        // groups get normalized once per group they appear in and
        // the upsert resolves to the last one (documented on the
        // class docblock).
        if ($mappings === []) {
            foreach ($client->devices() as $device) {
                yield $this->normalize($device);
            }

            return;
        }

        foreach (array_keys($mappings) as $groupId) {
            foreach ($client->devicesInGroup((string) $groupId) as $device) {
                yield $this->normalize($device, (string) $groupId);
            }
        }
    }

    private function buildClient(): PdqConnectClient
    {
        return new PdqConnectClient(
            baseUrl: $this->url() ?: PdqConnectClient::DEFAULT_BASE_URL,
            apiToken: (string) $this->credentialOrNull('api_token'),
        );
    }

    /**
     * Convert one PDQ device resource into the normalized record shape.
     * The device.id (a prefixed opaque string PDQ assigns) is the stable
     * per-record vendor key, everything else comes off attributes or
     * relationships.
     * $vendorGroupId is passed through from the pull loop when the
     * device came from a /groups/{id}/devices query. Null for the
     * no-group-mappings path, since /devices does not include group
     * membership and querying every device's groups would add one
     * API call per device.
     *
     * @param  array<string, mixed>  $device
     */
    private function normalize(array $device, ?string $vendorGroupId = null): HostInventoryRecord
    {
        $deviceId = (string) Arr::get($device, 'id');
        $attrs = is_array(Arr::get($device, 'attributes')) ? $device['attributes'] : [];

        return new HostInventoryRecord(
            sourceKey: $this->name(),
            sourceId: $deviceId,
            hostname: self::stringOrNull(Arr::get($attrs, 'name')),
            hardwareSerial: self::stringOrNull(Arr::get($attrs, 'serialNumber')),
            hardwareModel: self::stringOrNull(Arr::get($attrs, 'model')),
            manufacturer: self::stringOrNull(Arr::get($attrs, 'manufacturer')),
            primaryMac: self::stringOrNull(Arr::get($attrs, 'macAddress')),
            primaryIp: self::primaryIp($attrs),
            os: self::stringOrNull(Arr::get($attrs, 'osFullName')),
            osVersion: self::stringOrNull(Arr::get($attrs, 'osVersion')),
            lastSeen: $this->parseTimestamp(Arr::get($attrs, 'lastCheckinTime')),
            assignedUserName: self::stringOrNull(Arr::get($attrs, 'lastUserShortName')),
            vendorGroupId: $vendorGroupId,
            extra: [
                'pdq_connect_device_id' => $deviceId,
                'pdq_connect_last_user' => Arr::get($attrs, 'lastUser'),
                'pdq_connect_online' => Arr::has($attrs, 'online') ? (bool) Arr::get($attrs, 'online') : null,
                'pdq_connect_domain' => Arr::get($attrs, 'activeDirectory.domain'),
                'pdq_connect_public_ip' => Arr::get($attrs, 'publicIpAddress'),
                'pdq_connect_agent_version' => Arr::get($attrs, 'agentVersion'),
                'pdq_connect_last_boot' => Arr::get($attrs, 'lastBootUpTime'),
            ],
        );
    }

    /**
     * PDQ emits a networking[] array with one entry per NIC. Pick the
     * first entry whose adapter is Up and whose ipv4Address is not an
     * APIPA link-local (169.254.0.0/16), since those are reported on
     * every Windows machine with a disconnected wired NIC and are
     * useless as "the device's IP". Falls back to null when no usable
     * address is present (fully offline, cellular-only on NAT, etc).
     *
     * @param  array<string, mixed>  $attrs
     */
    private static function primaryIp(array $attrs): ?string
    {
        $nics = Arr::get($attrs, 'networking');
        if (! is_array($nics)) {
            return null;
        }

        foreach ($nics as $nic) {
            if (! is_array($nic)) {
                continue;
            }
            if (($nic['netAdapterStatus'] ?? null) !== 'Up') {
                continue;
            }
            $ip = $nic['ipv4Address'] ?? null;
            if (! is_string($ip) || $ip === '' || str_starts_with($ip, '169.254.')) {
                continue;
            }

            return $ip;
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
                $this->name().': skipped unparseable PDQ timestamp ('.var_export($value, true).'): '.$e->getMessage()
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
}
