<?php

namespace Tests\Feature\SyncAdapters\CustomHttp;

use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\Services\Network\PublicNetworkGuard;
use App\SyncAdapters\CustomHttp\CustomHttpAdapter;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Regression coverage for the sync-adapter DNS rebinding SSRF
 * reported at GHSA-73qg-25w8-wrgc. `ExternalUrl` validates the
 * hostname at save time, but nothing pinned the resolved IP for the
 * subsequent outbound request, so a hostname whose DNS rebinds to
 * a private address between save and pull reached internal targets.
 *
 * Fix routes every outbound request through
 * `PublicNetworkGuard::pinnedResolveEntry` (CURLOPT_RESOLVE) so the
 * connection goes to the IP checked at request time, not whatever
 * DNS returns a moment later.
 */
class CustomHttpAdapterDnsRebindingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Statuslabel::factory()->rtd()->create();
    }

    public function test_pull_aborts_when_hostname_resolves_to_a_private_ip_at_request_time(): void
    {
        $this->app->instance(PublicNetworkGuard::class, new class extends PublicNetworkGuard
        {
            public function pinnedResolveEntry(string $url): ?string
            {
                throw new \RuntimeException('possible DNS rebinding');
            }
        });

        Http::fake();

        $adapter = $this->configuredAdapter();
        $records = iterator_to_array($adapter->pull());

        $this->assertSame([], $records, 'A rebinding target must not yield any records.');
        Http::assertNothingSent();
    }

    public function test_pull_proceeds_when_pinned_resolver_returns_a_public_ip_entry(): void
    {
        $this->app->instance(PublicNetworkGuard::class, new class extends PublicNetworkGuard
        {
            public function pinnedResolveEntry(string $url): ?string
            {
                return 'vendor.example:443:203.0.113.42';
            }
        });

        Http::fake([
            'vendor.example/*' => Http::response([
                'data' => [
                    'devices' => [
                        [
                            'id' => '42',
                            'name' => 'host-42',
                            'serial' => 'SN-42',
                        ],
                    ],
                ],
            ], 200),
        ]);

        $adapter = $this->configuredAdapter();
        $records = iterator_to_array($adapter->pull());

        $this->assertCount(1, $records);
    }

    private function configuredAdapter(): CustomHttpAdapter
    {
        $instance = SyncAdapterInstance::create([
            'adapter_type' => 'custom_http',
            'label' => 'Rebinding Test '.uniqid('', true),
            'active' => true,
        ]);

        SyncAdapterConfig::put($instance->id, 'url', 'https://vendor.example/api');
        SyncAdapterConfig::put($instance->id, 'records_path', 'data.devices');
        SyncAdapterConfig::put($instance->id, 'source_id_path', 'id');
        SyncAdapterConfig::put($instance->id, 'field_path.hostname', 'name');
        SyncAdapterConfig::put($instance->id, 'field_path.serial', 'serial');

        return new CustomHttpAdapter($instance);
    }
}
