<?php

namespace App\SyncAdapters\SotiMobiControl;

use App\SyncAdapters\Traits\RetriesTransientHttpErrors;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Thin wrapper around the SOTI MobiControl REST API (v2, covers
 * MobiControl v13.0.0 through v15.6.0+). Owns auth, pagination, and
 * the device + device-group endpoints the sync adapter uses. Yields
 * raw decoded JSON, no normalization (that's the adapter's job).
 *
 * Auth: OAuth 2.0 Resource Owner Password Credentials grant. The SOTI
 * server admin registers an API client with `MCAdmin.exe APIClientAdd`
 * on the MobiControl server (Windows admin tool, not a web-UI
 * self-service step), which mints a Client ID + Client Secret. Snipe-IT
 * exchanges those plus a service-account username + password against
 * the tenant's `/token` endpoint for a short-lived access_token and
 * caches that token on this instance. The `/token` response includes
 * expires_in so the refresh cycle is tenant-controlled.
 *
 * SOTI API docs: https://soti.net/mc/help/v15.2/en/adminutility/tools/restapi.html
 */
class SotiMobiControlClient
{
    use RetriesTransientHttpErrors;

    public const DEFAULT_PAGE_SIZE = 50;

    private ?string $accessToken = null;

    private ?int $expiresAt = null;

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $clientId,
        private readonly string $clientSecret,
        private readonly string $username,
        private readonly string $password,
    ) {}

    /**
     * Iterate every device the service account can see, one page at a
     * time. Returns a generator so callers stream through large fleets
     * without holding the whole list in memory.
     *
     * SOTI paginates /devices/search with skip + take (offset / limit).
     * A short page is the terminal signal since the JSON envelope does
     * not surface total-count on every response shape.
     *
     * @return iterable<array<string, mixed>>
     */
    public function devices(int $pageSize = self::DEFAULT_PAGE_SIZE): iterable
    {
        $skip = 0;

        do {
            $response = $this->request()
                ->get('/MobiControl/api/devices/search', [
                    'skip' => $skip,
                    'take' => $pageSize,
                ])
                ->throw()
                ->json();

            $results = $this->extractDeviceArray($response);

            foreach ($results as $device) {
                yield $device;
            }

            $done = count($results) < $pageSize;
            $skip += $pageSize;
        } while (! $done);
    }

    /**
     * SOTI's /devices/search response wrapper has evolved across API
     * versions. Older builds return a flat JSON array. Newer builds
     * wrap the results under a top-level key (commonly `Items` or
     * `Result`). Walk the known shapes and fall back to the bare
     * payload if it already decodes to a list.
     *
     * @return array<int, array<string, mixed>>
     */
    private function extractDeviceArray(mixed $response): array
    {
        if (! is_array($response)) {
            return [];
        }

        foreach (['Items', 'Result', 'Results', 'Devices', 'data'] as $key) {
            if (isset($response[$key]) && is_array($response[$key])) {
                return array_values(array_filter(
                    $response[$key],
                    fn ($row): bool => is_array($row),
                ));
            }
        }

        // Bare list shape.
        if (array_is_list($response)) {
            return array_values(array_filter(
                $response,
                fn ($row): bool => is_array($row),
            ));
        }

        return [];
    }

    /**
     * List every device group visible to the tenant for the vendor-group
     * picker. SOTI device groups are hierarchical, we flatten to a one-
     * level list keyed by the group's Path (the stable identifier SOTI
     * recommends after v14.0.0 introduced reference IDs).
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function deviceGroups(): array
    {
        $response = $this->request()
            ->get('/MobiControl/api/devicegroups')
            ->throw()
            ->json();

        $groups = $this->extractDeviceArray($response);
        $out = [];

        foreach ($groups as $group) {
            $path = $group['Path'] ?? $group['path'] ?? null;
            $name = $group['Name'] ?? $group['name'] ?? $path;
            if (is_string($path) && is_string($name)) {
                $out[] = ['id' => $path, 'name' => $name];
            }
        }

        return $out;
    }

    /**
     * Write one custom attribute on one device. SOTI's custom attributes
     * are named slots defined in the tenant's attribute schema, so the
     * adapter asks the operator for the attribute name and we PUT the
     * value against that name.
     */
    public function updateDeviceCustomAttribute(string $deviceId, string $attributeName, string $value): void
    {
        $this->request()
            ->put('/MobiControl/api/devices/'.rawurlencode($deviceId).'/customAttributes/'.rawurlencode($attributeName), [
                'Value' => $value,
            ])
            ->throw();
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withOptions(['allow_redirects' => false])
            ->acceptJson()
            ->timeout(30)
            ->withHeaders([
                'Authorization' => 'Bearer '.$this->bearer(),
            ]);

        return $this->withTransientRetry($request);
    }

    /**
     * Exchange the four-credential Resource Owner Password set for a
     * short-lived access_token against the tenant's /token endpoint.
     * Cached on this instance with a 60-second buffer before expiry so
     * a slow sync does not present a token that is about to be rejected.
     */
    private function bearer(): string
    {
        $now = time();
        if ($this->accessToken !== null && $this->expiresAt !== null && $now < $this->expiresAt - 60) {
            return $this->accessToken;
        }

        $response = Http::asForm()
            ->withBasicAuth($this->clientId, $this->clientSecret)
            ->withOptions(['allow_redirects' => false])
            ->timeout(30)
            ->post(rtrim($this->baseUrl, '/').'/MobiControl/api/token', [
                'grant_type' => 'password',
                'username' => $this->username,
                'password' => $this->password,
            ])
            ->throw()
            ->json();

        $this->accessToken = (string) ($response['access_token'] ?? '');
        $expiresIn = (int) ($response['expires_in'] ?? 0);
        $this->expiresAt = $expiresIn > 0 ? $now + $expiresIn : null;

        return $this->accessToken;
    }
}
