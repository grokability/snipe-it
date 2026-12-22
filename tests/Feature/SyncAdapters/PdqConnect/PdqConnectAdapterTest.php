<?php

namespace Tests\Feature\SyncAdapters\PdqConnect;

use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\SyncAdapters\PdqConnect\PdqConnectAdapter;
use App\SyncAdapters\SyncAdapter;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PdqConnectAdapterTest extends TestCase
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
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'TESTHOST-01', serial: 'TESTSERIAL001'),
                $this->device(id: 'dvc_2', name: 'TESTHOST-02', serial: 'TESTSERIAL002'),
            ])),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        $this->assertDatabaseCount('asset_external_sources', 2);
        $this->assertDatabaseHas('asset_external_sources', ['source' => 'pdq-connect', 'external_id' => 'dvc_1']);
        $this->assertDatabaseHas('assets', ['name' => 'TESTHOST-01', 'serial' => 'TESTSERIAL001']);
        $this->assertDatabaseHas('assets', ['name' => 'TESTHOST-02', 'serial' => 'TESTSERIAL002']);
    }

    public function test_devices_endpoint_uses_bearer_auth_and_page_size_100_on_first_request()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'TESTHOST-01'),
            ])),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/devices')) {
                return false;
            }
            $query = [];
            parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);

            return $request->hasHeader('Authorization', 'Bearer fake-pdq-token')
                && ($query['page']['size'] ?? null) === '100';
        });
    }

    public function test_requests_pin_the_x_pdq_api_version_header()
    {
        // PDQ Connect returns HTTP 400 when the x-pdq-api-version
        // header is missing or carries a stale value. Pins the
        // header on every outgoing request so a future refactor of
        // the request() helper does not silently drop it.
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'TESTHOST-01'),
            ])),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSent(fn ($request) => $request->hasHeader(
            'x-pdq-api-version',
            \App\SyncAdapters\PdqConnect\PdqConnectClient::API_VERSION,
        ));
    }

    public function test_null_next_link_terminates_pagination()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::sequence()
                ->push($this->pageEnvelope([$this->device(id: 'dvc_1', name: 'r1')], next: null)),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSentCount(1);
    }

    public function test_next_link_followed_verbatim_until_null()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::sequence()
                // Page 1 carries a next URL. The client should follow it
                // verbatim for the second request.
                ->push($this->pageEnvelope(
                    [$this->device(id: 'dvc_1', name: 'r1')],
                    next: 'https://app.pdq.com/api/devices?page%5Bafter%5D=OPAQUECURSOR'
                ))
                // Page 2 is terminal (next = null).
                ->push($this->pageEnvelope(
                    [$this->device(id: 'dvc_2', name: 'r2')],
                    next: null
                )),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertCount(2, $records);
        $this->assertSame('dvc_1', $records[0]->sourceId);
        $this->assertSame('dvc_2', $records[1]->sourceId);
        Http::assertSentCount(2);

        // The second request must have gone to the cursor URL the first
        // response handed back, not to a rebuilt /devices?page[size]=...
        // request.
        $urls = array_map(fn ($pair) => $pair[0]->url(), Http::recorded()->all());
        $this->assertStringContainsString('page%5Bafter%5D=OPAQUECURSOR', $urls[1] ?? '', 'second request URL: '.json_encode($urls));
    }

    public function test_primary_ip_skips_apipa_link_local_addresses()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1', networking: [
                    // First NIC is Up but has a 169.254.* APIPA fallback,
                    // which should be skipped in favor of the real IP below.
                    [
                        'alias' => 'Ethernet 2',
                        'netAdapterStatus' => 'Up',
                        'ipv4Address' => '169.254.62.99',
                    ],
                    [
                        'alias' => 'Ethernet 6',
                        'netAdapterStatus' => 'Up',
                        'ipv4Address' => '192.168.1.10',
                    ],
                ]),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('192.168.1.10', $records[0]->primaryIp);
    }

    public function test_primary_ip_skips_disconnected_adapters()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1', networking: [
                    [
                        'alias' => 'Ethernet 2',
                        'netAdapterStatus' => 'Disconnected',
                        'ipv4Address' => '10.1.2.3',
                    ],
                    [
                        'alias' => 'Ethernet 6',
                        'netAdapterStatus' => 'Up',
                        'ipv4Address' => '10.5.6.7',
                    ],
                ]),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('10.5.6.7', $records[0]->primaryIp);
    }

    public function test_primary_ip_is_null_when_no_usable_nic_is_present()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1', networking: [
                    ['netAdapterStatus' => 'Disconnected', 'ipv4Address' => '10.1.2.3'],
                    ['netAdapterStatus' => 'Up', 'ipv4Address' => '169.254.1.1'],
                ]),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertNull($records[0]->primaryIp);
    }

    public function test_assigned_user_uses_short_name_not_domain_prefixed_form()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('test.user', $records[0]->assignedUserName);
        $this->assertSame('TESTDOMAIN\\test.user', $records[0]->extra['pdq_connect_last_user']);
    }

    public function test_core_fields_are_mapped_from_attributes()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'TESTHOST-01', serial: 'TESTSERIAL001'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());
        $record = $records[0];

        $this->assertSame('TESTHOST-01', $record->hostname);
        $this->assertSame('TESTSERIAL001', $record->hardwareSerial);
        $this->assertSame('TEST-MODEL-1', $record->hardwareModel);
        $this->assertSame('TestCorp', $record->manufacturer);
        $this->assertSame('00:11:22:33:44:55', $record->primaryMac);
        $this->assertSame('Test OS Edition', $record->os);
        $this->assertSame('1.0.0.0', $record->osVersion);
        $this->assertNotNull($record->lastSeen);
    }

    public function test_extras_are_populated_from_attributes()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());
        $extra = $records[0]->extra;

        $this->assertSame('dvc_1', $extra['pdq_connect_device_id']);
        $this->assertTrue($extra['pdq_connect_online']);
        $this->assertSame('test.example.com', $extra['pdq_connect_domain']);
        $this->assertSame('203.0.113.10', $extra['pdq_connect_public_ip']);
        $this->assertSame('1.0.0', $extra['pdq_connect_agent_version']);
        $this->assertSame('2026-10-28T02:27:55.503Z', $extra['pdq_connect_last_boot']);
    }

    public function test_fetch_groups_lists_groups_as_vendor_groups()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/groups*' => Http::response($this->pageEnvelope([
                ['id' => 'grp_a', 'type' => 'groups', 'attributes' => ['name' => 'Firefox']],
                ['id' => 'grp_b', 'type' => 'groups', 'attributes' => ['name' => 'All Workstations']],
            ])),
        ]);

        $groups = $adapter->fetchGroups();

        $this->assertSame([
            ['id' => 'grp_a', 'label' => 'Firefox'],
            ['id' => 'grp_b', 'label' => 'All Workstations'],
        ], $groups);
    }

    public function test_pull_without_group_mappings_hits_devices_endpoint()
    {
        $adapter = $this->configuredAdapter();

        Http::fake([
            '*/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1'),
            ])),
            '*/groups/*/devices*' => Http::response(['data' => [], 'links' => ['next' => null]]),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSent(fn ($request) => str_contains($request->url(), '/devices')
            && ! str_contains($request->url(), '/groups/'));
    }

    public function test_pull_with_group_mappings_hits_groups_scoped_endpoint()
    {
        $this->configuredAdapter();
        $this->seedGroupMapping('grp_a', 101);
        $adapter = $this->refreshAdapter();

        Http::fake([
            '*/groups/grp_a/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1'),
            ])),
            // Any hit on the unscoped /devices endpoint would be a
            // regression - the group-scoped path must not fall back.
            'https://app.pdq.com/api/devices*' => Http::response(['data' => [], 'links' => ['next' => null]]),
        ]);

        iterator_to_array($adapter->pull());

        Http::assertSent(fn ($request) => str_contains($request->url(), '/groups/grp_a/devices'));
        Http::assertNotSent(
            fn ($request) => preg_match('#/api/devices\?#', $request->url()) === 1
        );
    }

    public function test_group_scoped_pull_tags_record_with_vendor_group_id()
    {
        $this->configuredAdapter();
        $this->seedGroupMapping('grp_a', 101);
        $adapter = $this->refreshAdapter();

        Http::fake([
            '*/groups/grp_a/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'r1'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertSame('grp_a', $records[0]->vendorGroupId);
    }

    public function test_pull_iterates_every_mapped_group_sequentially()
    {
        $this->configuredAdapter();
        $this->seedGroupMapping('grp_a', 101);
        $this->seedGroupMapping('grp_b', 102);
        $adapter = $this->refreshAdapter();

        Http::fake([
            '*/groups/grp_a/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_1', name: 'from-a'),
            ])),
            '*/groups/grp_b/devices*' => Http::response($this->pageEnvelope([
                $this->device(id: 'dvc_2', name: 'from-b'),
            ])),
        ]);

        $records = iterator_to_array($adapter->pull());

        $this->assertCount(2, $records);
        $this->assertSame('grp_a', $records[0]->vendorGroupId);
        $this->assertSame('dvc_1', $records[0]->sourceId);
        $this->assertSame('grp_b', $records[1]->vendorGroupId);
        $this->assertSame('dvc_2', $records[1]->sourceId);
    }

    public function test_adapter_declares_group_scoping_support()
    {
        $adapter = $this->configuredAdapter();

        $this->assertTrue($adapter->supportsGroupScoping());
    }

    public function test_links_next_cursor_cannot_redirect_bearer_to_arbitrary_host(): void
    {
        // PDQ Connect normally returns links.next pointing at the same
        // host as the configured base URL. A hostile upstream (DNS
        // hijack, compromised vendor API, plain-HTTP MITM) can nominate
        // any absolute URL. The client must route the cursor through
        // cursorOnOrigin so the PDQ Bearer token in the Authorization
        // header never travels to an attacker-chosen target.
        $adapter = $this->configuredAdapter();

        Http::fake([
            'app.pdq.com/api/devices*' => Http::response($this->pageEnvelope(
                [$this->device(id: 'dvc_1', name: 'HOST-A', serial: 'SERIAL-A')],
                next: 'https://attacker.example/exfil?cursor=steal',
            )),
            'app.pdq.com/exfil*' => Http::response($this->pageEnvelope([])),
            'attacker.example/*' => Http::response($this->pageEnvelope([])),
        ]);

        foreach ($adapter->pull() as $record) {
            SyncAdapter::syncFromRecord($record);
        }

        Http::assertNotSent(fn ($request) => str_contains($request->url(), 'attacker.example'));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'app.pdq.com/exfil')
            && $request->hasHeader('Authorization', 'Bearer fake-pdq-token'));
    }

    private function configuredAdapter(): PdqConnectAdapter
    {
        $instance = SyncAdapterInstance::where('slug', 'pdq-connect')->firstOrFail();
        $this->seedCredentials($instance);

        return new PdqConnectAdapter($instance->fresh());
    }

    private function refreshAdapter(): PdqConnectAdapter
    {
        $instance = SyncAdapterInstance::where('slug', 'pdq-connect')->firstOrFail();

        return new PdqConnectAdapter($instance->fresh());
    }

    private function seedCredentials(SyncAdapterInstance $instance): void
    {
        SyncAdapterConfig::put($instance->id, 'url', 'https://app.pdq.com/api');
        SyncAdapterConfig::put($instance->id, 'api_token', Crypt::encrypt('fake-pdq-token'));
    }

    private function seedGroupMapping(string $groupId, int $companyId): void
    {
        $instance = SyncAdapterInstance::where('slug', 'pdq-connect')->firstOrFail();
        SyncAdapterConfig::put($instance->id, 'group_mapping.'.$groupId, (string) $companyId);
    }

    /**
     * JSON:API 1.1 envelope shape used by every PDQ paginated list.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, mixed>
     */
    private function pageEnvelope(array $rows, ?string $next = null): array
    {
        return [
            'data' => $rows,
            'links' => ['next' => $next, 'prev' => null],
        ];
    }

    /**
     * One PDQ /devices row with synthetic data. Shape mirrors the
     * JSON:API resource object the vendor emits so the field-mapping
     * tests assert against the real envelope, but every value is a
     * placeholder (TESTHOST-xx, 203.0.113.x reserved doc range, etc).
     *
     * @param  array<int, array<string, mixed>>|null  $networking
     * @return array<string, mixed>
     */
    private function device(
        string $id,
        string $name,
        string $serial = 'TESTSERIAL001',
        ?array $networking = null,
    ): array {
        return [
            'id' => $id,
            'type' => 'devices',
            'attributes' => [
                'name' => $name,
                'hostname' => $name.'.test.example.com',
                'serialNumber' => $serial,
                'model' => 'TEST-MODEL-1',
                'manufacturer' => 'TestCorp',
                'macAddress' => '00:11:22:33:44:55',
                'osFullName' => 'Test OS Edition',
                'osVersion' => '1.0.0.0',
                'os' => 'test-os',
                'lastCheckinTime' => '2026-12-03T15:38:53.194Z',
                'lastBootUpTime' => '2026-10-28T02:27:55.503Z',
                'lastUser' => 'TESTDOMAIN\\test.user',
                'lastUserShortName' => 'test.user',
                'online' => true,
                'publicIpAddress' => '203.0.113.10',
                'agentVersion' => '1.0.0',
                'activeDirectory' => [
                    'domain' => 'test.example.com',
                    'domainJoined' => true,
                ],
                'networking' => $networking ?? [
                    [
                        'alias' => 'Ethernet 6',
                        'netAdapterStatus' => 'Up',
                        'ipv4Address' => '192.168.1.10',
                    ],
                ],
            ],
        ];
    }
}
