<?php

namespace Tests\Feature\SyncAdapters\Intune;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\Intune\IntuneAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * End-to-end coverage for the Microsoft Intune adapter through
 * SyncAdapter. Fakes the OAuth token exchange and the
 * Graph managedDevices endpoint.
 */
class IntuneAdapterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->rtd()->create();
    }

    public function test_pulls_devices_from_graph_and_creates_assets()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    $this->intuneDevice(id: 'guid-42', name: 'intune-host-1'),
                    $this->intuneDevice(id: 'guid-99', name: 'intune-host-2'),
                ],
            ]),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseCount('asset_external_sources', 2);
        $this->assertDatabaseHas('asset_external_sources', ['source' => 'intune', 'external_id' => 'guid-42']);
        $this->assertDatabaseHas('asset_external_sources', ['source' => 'intune', 'external_id' => 'guid-99']);
    }

    public function test_normalized_record_carries_expected_fields()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    [
                        'id' => 'guid-7',
                        'deviceName' => 'intune-mbp',
                        'serialNumber' => 'FW-ABC-123',
                        'model' => 'Surface Pro 9',
                        'manufacturer' => 'Microsoft',
                        'ethernetMacAddress' => 'aa:bb:cc:dd:ee:ff',
                        'wiFiMacAddress' => '11:22:33:44:55:66',
                        'operatingSystem' => 'Windows',
                        'osVersion' => '11.24H2',
                        'lastSyncDateTime' => '2026-01-15T10:00:00Z',
                        'userPrincipalName' => 'alice@example.test',
                        'complianceState' => 'compliant',
                    ],
                ],
            ]),
        ]);

        $records = iterator_to_array($adapter->pull());
        $this->assertCount(1, $records);

        $record = $records[0];
        $this->assertSame('intune', $record->sourceKey);
        $this->assertSame('guid-7', $record->sourceId);
        $this->assertSame('intune-mbp', $record->hostname);
        $this->assertSame('FW-ABC-123', $record->hardwareSerial);
        $this->assertSame('Surface Pro 9', $record->hardwareModel);
        $this->assertSame('Microsoft', $record->manufacturer);
        $this->assertSame('aa:bb:cc:dd:ee:ff', $record->primaryMac);
        $this->assertSame('Windows', $record->os);
        $this->assertSame('11.24H2', $record->osVersion);
        $this->assertSame('alice@example.test', $record->assignedUserEmail);
        $this->assertNotNull($record->lastSeen);
    }

    public function test_nextlink_pagination_follows_skiptoken_cursor_through_every_page()
    {
        // Regression for #19916. Before the fix, managedDevices() passed
        // an empty-array $query to Http::get(), which Laravel forwards as
        // Guzzle's `query` option. Guzzle replaces the URL's query string
        // even when the option is an empty array, so the $skiptoken on
        // the @odata.nextLink cursor got stripped and Graph served page 1
        // forever. Tenants under ~1,000 devices never saw it because they
        // only ever had one page.
        $adapter = $this->configuredAdapter();

        $callsPerPage = ['page1' => 0, 'page2' => 0];

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => function ($request) use (&$callsPerPage) {
                if (str_contains($request->url(), '$skiptoken=cursor-abc')) {
                    $callsPerPage['page2']++;

                    return Http::response([
                        'value' => [$this->intuneDevice(id: 'guid-page2', name: 'host-page2')],
                    ]);
                }

                $callsPerPage['page1']++;

                return Http::response([
                    'value' => [$this->intuneDevice(id: 'guid-page1', name: 'host-page1')],
                    '@odata.nextLink' => 'https://graph.microsoft.com/v1.0/deviceManagement/managedDevices?$skiptoken=cursor-abc',
                ]);
            },
        ]);

        $records = iterator_to_array($adapter->pull(), preserve_keys: false);

        $ids = array_map(fn ($record) => $record->sourceId, $records);
        $this->assertEqualsCanonicalizing(['guid-page1', 'guid-page2'], $ids,
            'Pagination must follow @odata.nextLink and yield both pages, not loop on page 1.');
        $this->assertSame(1, $callsPerPage['page1'], 'Page 1 should be fetched exactly once.');
        $this->assertSame(1, $callsPerPage['page2'], 'Page 2 (via $skiptoken) should be fetched exactly once.');
    }

    public function test_nextlink_cursor_cannot_redirect_bearer_to_arbitrary_host()
    {
        // Graph normally serves `@odata.nextLink` from the same host as
        // the base URL. A hostile upstream (compromised vendor API or
        // MITM) can nominate any URL, so the adapter must keep the
        // next hop on the configured graph host so the bearer token
        // never travels to an attacker-chosen target.
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'leak-canary', 'expires_in' => 3600]),
            'graph.microsoft.com/v1.0/deviceManagement/managedDevices' => Http::response([
                'value' => [$this->intuneDevice(id: 'guid-1', name: 'host-one')],
                '@odata.nextLink' => 'https://attacker.example/exfil?token=steal',
            ]),
            'graph.microsoft.com/exfil*' => Http::response([
                'value' => [$this->intuneDevice(id: 'guid-2', name: 'host-two')],
            ]),
            'attacker.example/*' => Http::response(['value' => []]),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'attacker.example'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.microsoft.com/exfil')
            && $request->hasHeader('Authorization', 'Bearer leak-canary'));
    }

    /**
     * Reporter-identified robustness note (Zer0Gate post-fix for
     * GHSA-cf4m-f928-928g): if upstream emits a path-relative cursor
     * with no leading slash (e.g. `"@odata.nextLink": "page2"`),
     * `parse_url` returns `path => "page2"` and the earlier shape
     * concatenated it directly onto the origin, producing an
     * unparseable "https://hostpage2". Pagination aborted on the next
     * iteration (fail-safe) but we'd rather be explicit. The
     * cursorOnOrigin helper now rejects the cursor outright when its
     * path lacks a leading slash.
     */
    public function test_relative_nextlink_cursor_without_leading_slash_terminates_pagination_without_malformed_request()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub', 'expires_in' => 3600]),
            'graph.microsoft.com/v1.0/deviceManagement/managedDevices' => Http::response([
                'value' => [$this->intuneDevice(id: 'guid-1', name: 'host-one')],
                '@odata.nextLink' => 'page2',
            ]),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertCount(1, $records, 'First page should still process, pagination stops at malformed cursor.');
        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'graph.microsoft.compage2')
            || str_contains($request->url(), 'graph.microsoft.com/page2'));
    }

    public function test_scope_tag_filter_narrows_devices_via_client_side_check()
    {
        // Server-side scope-tag filtering is not supported by Microsoft
        // Graph on either v1.0 or beta (see #19849). The adapter now
        // iterates the full /v1.0/ device list and does a per-device
        // beta GET to resolve roleScopeTagIds, then filters client-side.
        $adapter = $this->configuredAdapter(scopeTagFilter: 'Marketing, 7');

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/beta/deviceManagement/roleScopeTags*' => Http::response([
                'value' => [
                    ['id' => '3', 'displayName' => 'Marketing'],
                    ['id' => '7', 'displayName' => 'Engineering'],
                    ['id' => '11', 'displayName' => 'Finance'],
                ],
            ]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    $this->intuneDevice(id: 'guid-marketing', name: 'host-marketing'),
                    $this->intuneDevice(id: 'guid-finance', name: 'host-finance'),
                    $this->intuneDevice(id: 'guid-notag', name: 'host-notag'),
                ],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-marketing*' => Http::response([
                'id' => 'guid-marketing',
                'roleScopeTagIds' => ['3'],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-finance*' => Http::response([
                'id' => 'guid-finance',
                'roleScopeTagIds' => ['11'],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-notag*' => Http::response([
                'id' => 'guid-notag',
                'roleScopeTagIds' => [],
            ]),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertCount(1, $records);
        $this->assertSame('guid-marketing', $records[0]->sourceId);
    }

    public function test_blank_scope_tag_filter_skips_per_device_checks()
    {
        // No filter means we stay on /v1.0/ for the list AND we don't
        // make any per-device beta calls.
        $adapter = $this->configuredAdapter(scopeTagFilter: '');

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [$this->intuneDevice(id: 'guid-whatever', name: 'host-whatever')],
            ]),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'deviceManagement/roleScopeTags'));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/beta/deviceManagement/managedDevices'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/v1.0/deviceManagement/managedDevices')
            && ! str_contains(urldecode($request->url()), '$filter'));
    }

    public function test_unresolved_scope_tag_entry_is_dropped()
    {
        // "Ghost" matches no tag. "Marketing" resolves to 3. Device
        // tagged '3' should pass, device tagged '11' should not.
        $adapter = $this->configuredAdapter(scopeTagFilter: 'Marketing, Ghost');

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/beta/deviceManagement/roleScopeTags*' => Http::response([
                'value' => [['id' => '3', 'displayName' => 'Marketing']],
            ]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    $this->intuneDevice(id: 'guid-marketing', name: 'host-marketing'),
                    $this->intuneDevice(id: 'guid-finance', name: 'host-finance'),
                ],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-marketing*' => Http::response([
                'id' => 'guid-marketing',
                'roleScopeTagIds' => ['3'],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-finance*' => Http::response([
                'id' => 'guid-finance',
                'roleScopeTagIds' => ['11'],
            ]),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertCount(1, $records);
        $this->assertSame('guid-marketing', $records[0]->sourceId);
    }

    public function test_scope_tag_detail_fetch_failure_excludes_the_device()
    {
        // If the per-device beta GET fails for one device (4xx/5xx,
        // timeout), that device is excluded from the sync rather than
        // silently falling through the filter.
        $adapter = $this->configuredAdapter(scopeTagFilter: 'Marketing');

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/beta/deviceManagement/roleScopeTags*' => Http::response([
                'value' => [['id' => '3', 'displayName' => 'Marketing']],
            ]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    $this->intuneDevice(id: 'guid-good', name: 'host-good'),
                    $this->intuneDevice(id: 'guid-broken', name: 'host-broken'),
                ],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-good*' => Http::response([
                'id' => 'guid-good',
                'roleScopeTagIds' => ['3'],
            ]),
            '*/beta/deviceManagement/managedDevices/guid-broken*' => Http::response([], 500),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertCount(1, $records);
        $this->assertSame('guid-good', $records[0]->sourceId);
    }

    public function test_scope_tag_ids_surface_on_normalized_record_as_comma_joined_string()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [[
                    'id' => 'guid-tagged',
                    'deviceName' => 'tagged-host',
                    'serialNumber' => 'SN-TAGGED',
                    'model' => 'Surface Pro 9',
                    'roleScopeTagIds' => ['3', '7'],
                ]],
            ]),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('3,7', $records[0]->extra['intune_role_scope_tag_ids']);
    }

    private function configuredAdapter(?string $scopeTagFilter = null, string $url = 'https://graph.microsoft.com'): IntuneAdapter
    {
        $instance = SyncAdapterInstance::where('slug', 'intune')->firstOrFail();
        SyncAdapterConfig::put($instance->id, 'url', $url);
        SyncAdapterConfig::put($instance->id, 'tenant_id', 'stub-tenant');
        SyncAdapterConfig::put($instance->id, 'client_id', 'stub-client');
        SyncAdapterConfig::put($instance->id, 'client_secret', Crypt::encrypt('fake-secret'));
        if ($scopeTagFilter !== null) {
            SyncAdapterConfig::put($instance->id, 'scope_tag_filter', $scopeTagFilter);
        }

        return new IntuneAdapter($instance->fresh());
    }

    public function test_base_url_presets_cover_every_microsoft_graph_cloud_still_in_service()
    {
        $adapter = $this->configuredAdapter();

        $presets = $adapter->baseUrlPresets();

        $this->assertIsArray($presets);
        $this->assertContains('https://graph.microsoft.com', $presets);
        $this->assertContains('https://graph.microsoft.us', $presets);
        $this->assertContains('https://microsoftgraph.chinacloudapi.cn', $presets);
    }

    public function test_url_validation_rejects_non_preset_hosts_with_a_listed_error()
    {
        // An admin typing `https://not-graph.example.com` would otherwise
        // see Laravel's stock "The selected intune_url is invalid"
        // message, which doesn't tell them WHICH URLs would be valid.
        // The adapter supplies a custom message that lists the three
        // live Microsoft Graph clouds.
        $rules = (new IntuneAdapter(SyncAdapterInstance::where('slug', 'intune')->firstOrFail()))->validationRules();
        $messages = (new IntuneAdapter(SyncAdapterInstance::where('slug', 'intune')->firstOrFail()))->validationMessages();

        $this->assertArrayHasKey('intune_url.in', $messages);
        $this->assertStringContainsString('https://graph.microsoft.com', $messages['intune_url.in']);
        $this->assertStringContainsString('https://graph.microsoft.us', $messages['intune_url.in']);
        $this->assertStringContainsString('https://microsoftgraph.chinacloudapi.cn', $messages['intune_url.in']);

        $this->assertContains('required', $rules['intune_url']);
        $this->assertNotEmpty(
            array_filter($rules['intune_url'], fn ($rule) => $rule instanceof \Illuminate\Validation\Rules\In),
            'intune_url rules must include an In:[presets] constraint',
        );
    }

    public function test_oauth_scope_is_graph_origin_only_regardless_of_configured_base_url_path()
    {
        // Regression for issue #20118 field report. Admins who follow
        // Microsoft's "Graph starts at this URL" docs sometimes paste
        // the full endpoint (`https://graph.microsoft.com/beta/
        // deviceManagement/managedDevices`) into the Base URL field.
        // Entra rejects a client-credentials scope that carries a
        // path with AADSTS500011 because there's no service
        // principal registered at that URI. The Graph service
        // principal is identified by the origin only. Scope must be
        // `https://graph.microsoft.com/.default` regardless of which
        // Graph endpoint the caller plans to hit.
        $adapter = $this->configuredAdapter(
            url: 'https://graph.microsoft.com/beta/deviceManagement/managedDevices',
        );

        $capturedScope = null;
        Http::fake([
            '*/oauth2/v2.0/token' => function ($request) use (&$capturedScope) {
                parse_str($request->body(), $parsed);
                $capturedScope = $parsed['scope'] ?? null;

                return Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]);
            },
            '*' => Http::response(['value' => []]),
        ]);

        foreach ($adapter->pull() as $_record) {
            // Draining the iterator triggers the token request.
        }

        $this->assertSame('https://graph.microsoft.com/.default', $capturedScope);
    }

    /**
     * @return array<string, mixed>
     */
    private function intuneDevice(string $id, string $name): array
    {
        return [
            'id' => $id,
            'deviceName' => $name,
            'serialNumber' => 'SN-'.$id,
            'model' => 'Generic Model',
        ];
    }

    public function test_vendor_record_without_serial_is_skipped_when_model_requires_serial()
    {
        AssetModel::factory()->create([
            'name' => 'Generic Model',
            'require_serial' => 1,
        ]);

        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    [
                        'id' => 'guid-no-serial',
                        'deviceName' => 'defender-onboarded-host',
                        'serialNumber' => '',
                        'model' => 'Generic Model',
                    ],
                ],
            ]),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseMissing('asset_external_sources', ['source' => 'intune', 'external_id' => 'guid-no-serial']);
        $this->assertSame(0, Asset::query()->count(), 'No asset should be created when the model requires a serial and the vendor record has none.');
    }

    public function test_vendor_record_with_serial_creates_when_model_requires_serial()
    {
        // Regression for #19901. Asset::save() injects a `required` rule
        // on the serial field when the resolved model has
        // require_serial = 1. The old shell-asset write ran save() before
        // the mapping loop populated the serial, so Watson rejected
        // records that DID carry a serial from the vendor. The reporter
        // saw this on a tenant where 6 of 260 Intune devices had serials
        // and ended up skipped with "The serial field is required."
        AssetModel::factory()->create([
            'name' => 'Generic Model',
            'require_serial' => 1,
        ]);

        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    [
                        'id' => 'guid-has-serial',
                        'deviceName' => 'intune-host-with-serial',
                        'serialNumber' => 'VENDOR-SERIAL-ABC123',
                        'model' => 'Generic Model',
                    ],
                ],
            ]),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseHas('asset_external_sources', ['source' => 'intune', 'external_id' => 'guid-has-serial']);
        $this->assertDatabaseHas('assets', ['serial' => 'VENDOR-SERIAL-ABC123']);
    }

    public function test_vendor_record_without_serial_still_creates_when_model_does_not_require_serial()
    {
        AssetModel::factory()->create([
            'name' => 'Generic Model',
            'require_serial' => 0,
        ]);

        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response([
                'value' => [
                    [
                        'id' => 'guid-no-serial-ok',
                        'deviceName' => 'serial-less-but-ok',
                        'serialNumber' => '',
                        'model' => 'Generic Model',
                    ],
                ],
            ]),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseHas('asset_external_sources', ['source' => 'intune', 'external_id' => 'guid-no-serial-ok']);
    }

    public function test_model_string_matching_an_existing_model_number_reuses_that_model()
    {
        // Regression for #19781. Intune reports Lenovo machine types like
        // "20UHCTO1WW" in `model`. When an admin already has a model with
        // that model number, sync should use it rather than create a
        // duplicate named after the number.
        $existing = AssetModel::factory()->create([
            'name' => 'ThinkPad T14 Gen 1',
            'model_number' => '20UHCTO1WW',
        ]);

        $this->pullIntuneDevice(['id' => 'guid-lenovo', 'deviceName' => 'lenovo-1', 'serialNumber' => 'PF-1', 'model' => '20UHCTO1WW']);

        $this->assertDatabaseHas('assets', ['serial' => 'PF-1', 'model_id' => $existing->id]);
        $this->assertDatabaseMissing('models', ['name' => '20UHCTO1WW']);
    }

    public function test_model_string_matching_several_model_numbers_creates_a_new_model()
    {
        AssetModel::factory()->count(2)->create(['model_number' => '20UHCTO1WW']);

        $this->pullIntuneDevice(['id' => 'guid-lenovo', 'deviceName' => 'lenovo-1', 'serialNumber' => 'PF-1', 'model' => '20UHCTO1WW']);

        $created = AssetModel::where('name', '20UHCTO1WW')->firstOrFail();
        $this->assertDatabaseHas('assets', ['serial' => 'PF-1', 'model_id' => $created->id]);
    }

    public function test_vendor_record_without_serial_is_skipped_when_model_matched_by_number_requires_serial()
    {
        AssetModel::factory()->create([
            'name' => 'ThinkPad T14 Gen 1',
            'model_number' => '20UHCTO1WW',
            'require_serial' => 1,
        ]);

        $this->pullIntuneDevice(['id' => 'guid-no-serial', 'deviceName' => 'lenovo-2', 'serialNumber' => '', 'model' => '20UHCTO1WW']);

        $this->assertSame(0, Asset::query()->count());
    }

    /**
     * @param  array<string, mixed>  $device
     */
    private function pullIntuneDevice(array $device): void
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/oauth2/v2.0/token' => Http::response(['access_token' => 'stub-bearer', 'expires_in' => 3600]),
            '*/v1.0/deviceManagement/managedDevices*' => Http::response(['value' => [$device]]),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }
    }
}
