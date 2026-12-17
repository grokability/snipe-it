<?php

namespace App\SyncAdapters\PdqConnect;

use App\SyncAdapters\Traits\KeepsCursorOnOrigin;
use App\SyncAdapters\Traits\RetriesTransientHttpErrors;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Thin wrapper around the PDQ Connect REST API. Owns auth + cursor
 * pagination for the endpoints the sync adapter uses. Yields raw
 * JSON:API `data` entries, no normalization (that's the adapter's job).
 *
 * Auth: Bearer token minted at https://app.pdq.com under the org's
 * settings. Sent verbatim as `Authorization: Bearer {key}` per the
 * PDQ spec's securitySchemes.authorization entry.
 *
 * Pagination: JSON:API 1.1 cursor style. First request sets
 * `page[size]=100` (PDQ's documented max). Each response envelope
 * carries a `links.next` URL. Follow it verbatim (opaque cursor, do
 * not rebuild) until null. A full page always carries a next link, so
 * the terminal page can be empty.
 *
 * Rate limits: PDQ returns 429 when the org exceeds its throughput
 * budget. The shared RetriesTransientHttpErrors trait honors
 * Retry-After with exponential backoff, so a throttled page does not
 * abort the pull.
 *
 * PDQ API spec: https://app.pdq.com/api-docs
 */
class PdqConnectClient
{
    use KeepsCursorOnOrigin;
    use RetriesTransientHttpErrors;

    public const DEFAULT_PAGE_SIZE = 100;

    public const DEFAULT_BASE_URL = 'https://app.pdq.com/api';

    /**
     * PDQ Connect pins API behavior per request via the
     * x-pdq-api-version header. Requests without one (or with an
     * expired value) are rejected with HTTP 400 and a message
     * naming the accepted set.
     *
     * PDQ API docs: https://app.pdq.com/api-docs
     */
    public const API_VERSION = '2026-10-20';

    public function __construct(
        private readonly string $baseUrl,
        private readonly string $apiToken,
    ) {}

    /**
     * Iterate every device in the PDQ org, one page at a time. Returns
     * a generator so callers stream through large fleets without
     * holding the whole list in memory.
     *
     * Each yielded row is the raw JSON:API resource object (keys: id,
     * type, attributes, relationships). The adapter picks the fields
     * it cares about during normalize().
     *
     * @return iterable<array<string, mixed>>
     */
    public function devices(int $pageSize = self::DEFAULT_PAGE_SIZE): iterable
    {
        yield from $this->paginate('/devices', $pageSize);
    }

    /**
     * Iterate every device in one PDQ group. Same JSON:API resource
     * shape as devices(), same opaque-cursor paging. Used by the
     * adapter when the admin has configured per-group company
     * mappings, since /devices has no filter[groupId] parameter and
     * the only way to narrow is to hit /groups/{id}/devices.
     *
     * @return iterable<array<string, mixed>>
     */
    public function devicesInGroup(string $groupId, int $pageSize = self::DEFAULT_PAGE_SIZE): iterable
    {
        yield from $this->paginate('/groups/'.rawurlencode($groupId).'/devices', $pageSize);
    }

    /**
     * List every group in the PDQ org for the vendor-group picker.
     * Real-world group counts stay in the dozens even on large
     * tenants (groups are admin-curated, not auto-generated per
     * device), so a flat array return is fine.
     *
     * @return array<int, array{id: string, name: string}>
     */
    public function groups(): array
    {
        $out = [];

        foreach ($this->paginate('/groups', self::DEFAULT_PAGE_SIZE) as $group) {
            $id = $group['id'] ?? null;
            $name = $group['attributes']['name'] ?? null;
            if (is_string($id) && $id !== '' && is_string($name)) {
                $out[] = ['id' => $id, 'name' => $name];
            }
        }

        return $out;
    }

    /**
     * JSON:API cursor-paginated GET. First request sets page[size],
     * then follows links.next verbatim until null. Yields each
     * `data[]` entry from every page.
     *
     * @return iterable<array<string, mixed>>
     */
    private function paginate(string $path, int $pageSize): iterable
    {
        $origin = $this->configuredOrigin($this->baseUrl);
        $url = $path;
        $query = ['page[size]' => $pageSize];

        while ($url !== null) {
            $httpResponse = $this->request()
                ->get($url, $query)
                ->throw();

            $response = $httpResponse->json();

            $data = is_array($response['data'] ?? null) ? $response['data'] : [];

            // Per-page breadcrumb for diagnosing "vendor returned no
            // records" reports.
            $rowCount = count($data);
            if ($rowCount === 0) {
                Log::channel('sync-adapters')->info('pdq-connect paginate empty page', [
                    'url' => (string) $httpResponse->effectiveUri(),
                    'status' => $httpResponse->status(),
                    'body_preview' => substr((string) $httpResponse->body(), 0, 500),
                ]);
            } else {
                Log::channel('sync-adapters')->info('pdq-connect paginate', [
                    'url' => (string) $httpResponse->effectiveUri(),
                    'status' => $httpResponse->status(),
                    'rows' => $rowCount,
                ]);
            }

            foreach ($data as $row) {
                yield $row;
            }

            // Follow links.next after routing through cursorOnOrigin so
            // a hostile upstream that nominates a cross-host URL cannot
            // redirect the next request (and its Bearer token) to an
            // attacker-chosen target. Laravel's Http::get merges the
            // $query array into the URL rather than preserving whatever
            // query string the URL already carries, so splitUrl pulls
            // the cursor out of the URL into the query bag and passes
            // it through to prevent cursor loss.
            $next = $this->cursorOnOrigin($response['links']['next'] ?? null, $origin);
            if ($next !== null) {
                [$url, $query] = $this->splitUrl($next);
            } else {
                $url = null;
            }
        }
    }

    /**
     * Break a next-page URL into (url, query) so Http::get re-merges
     * it correctly. `parse_str` reverses PHP's standard
     * bracket-encoded keys back into nested arrays, which is what
     * Guzzle expects on the way out.
     *
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function splitUrl(string $url): array
    {
        $qs = parse_url($url, PHP_URL_QUERY);
        if (! is_string($qs) || $qs === '') {
            return [$url, []];
        }

        $query = [];
        parse_str($qs, $query);

        // Strip the `?...` tail so Http::get rebuilds it from the
        // parsed query bag instead of double-encoding bracket chars.
        $base = strtok($url, '?');

        return [$base !== false ? $base : $url, $query];
    }

    private function request(): PendingRequest
    {
        $request = Http::baseUrl(rtrim($this->baseUrl, '/'))
            ->withOptions(['allow_redirects' => false])
            ->acceptJson()
            ->timeout(30)
            ->withToken($this->apiToken)
            ->withHeader('x-pdq-api-version', self::API_VERSION);

        return $this->withTransientRetry($request);
    }
}
