<?php

namespace App\SyncAdapters\NetBox;

use App\SyncAdapters\Traits\RetriesTransientHttpErrors;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the NetBox v4 REST API. Owns auth + pagination
 * for the endpoints the sync adapter uses. Yields raw decoded JSON,
 * no normalization (that's the adapter's job).
 *
 * Auth: Personal API Token minted at /user/api-tokens/ in the NetBox
 * UI. Sent as `Authorization: Token {key}` per NetBox's documented
 * primary auth path. OAuth2 is also available in NetBox v4 via
 * django-oauth-toolkit but needs the admin to run through an
 * out-of-band authorization_code dance to mint a refresh_token, which
 * is awkward onboarding for an unattended sync. We may add OAuth as a
 * second mode later if demand materializes.
 *
 * NetBox API reference: https://netboxlabs.com/docs/netbox/features/api-integration/
 */
class NetBoxClient
{
    use RetriesTransientHttpErrors;

    public const DEFAULT_PAGE_SIZE = 50;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiToken,
    ) {}

    /**
     * Iterate every device the tenant can see, one page at a time.
     * Returns a generator so callers stream through large fleets
     * without holding the whole list in memory.
     *
     * Each device row carries id / name / serial / asset_tag /
     * device_type (with nested manufacturer + model) / role / platform
     * / site / rack / status / primary_ip4 / primary_ip6 /
     * primary_mac_address (NetBox 4.2+) / url / last_updated per the
     * v4 schema. The adapter picks the fields it cares about.
     *
     * @return iterable<array<string, mixed>>
     */
    public function devices(int $pageSize = self::DEFAULT_PAGE_SIZE): iterable
    {
        $offset = 0;

        do {
            $response = $this->request()
                ->get('/api/dcim/devices/', [
                    'limit' => $pageSize,
                    'offset' => $offset,
                ])
                ->throw()
                ->json();

            $results = is_array($response['results'] ?? null) ? $response['results'] : [];

            foreach ($results as $device) {
                yield $device;
            }

            // NetBox returns a `next` URL when more pages exist and
            // null when the current page is terminal. A short page is
            // the equivalent terminal signal and avoids us having to
            // parse the full `next` URL.
            $done = count($results) < $pageSize || ($response['next'] ?? null) === null;
            $offset += $pageSize;
        } while (! $done);
    }

    /**
     * List every site visible to the tenant for the vendor-group picker.
     * Real-world site counts are small (dozens, not thousands), so no
     * generator shape, flat array return.
     *
     * @return array<int, array{id: int, name: string}>
     */
    public function sites(): array
    {
        $out = [];
        $offset = 0;

        do {
            $response = $this->request()
                ->get('/api/dcim/sites/', [
                    'limit' => self::DEFAULT_PAGE_SIZE,
                    'offset' => $offset,
                ])
                ->throw()
                ->json();

            $results = is_array($response['results'] ?? null) ? $response['results'] : [];

            foreach ($results as $site) {
                $id = $site['id'] ?? null;
                $name = $site['name'] ?? null;
                if (is_int($id) && is_string($name)) {
                    $out[] = ['id' => $id, 'name' => $name];
                }
            }

            $done = count($results) < self::DEFAULT_PAGE_SIZE || ($response['next'] ?? null) === null;
            $offset += self::DEFAULT_PAGE_SIZE;
        } while (! $done);

        return $out;
    }

    /**
     * Patch one device. Used by the push path to write Snipe-IT's
     * asset_tag back into NetBox's own asset_tag field.
     *
     * @param  array<string, mixed>  $payload
     */
    public function updateDevice(int|string $deviceId, array $payload): void
    {
        $this->request()
            ->patch('/api/dcim/devices/'.(int) $deviceId.'/', $payload)
            ->throw();
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withOptions(['allow_redirects' => false])
            ->acceptJson()
            ->timeout(30)
            ->withHeaders([
                'Authorization' => 'Token '.$this->apiToken,
            ]);

        return $this->withTransientRetry($request);
    }
}
