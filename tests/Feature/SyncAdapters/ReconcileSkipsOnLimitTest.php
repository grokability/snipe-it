<?php

namespace Tests\Feature\SyncAdapters;

use App\Models\Asset;
use App\Models\AssetExternalSource;
use App\Models\Statuslabel;
use App\Models\SyncAdapterConfig;
use App\Models\SyncAdapterInstance;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    Statuslabel::factory()->rtd()->create();
});

function configureFleetWithArchiveMissing(): SyncAdapterInstance
{
    $fleet = SyncAdapterInstance::where('slug', 'fleet')->firstOrFail();
    $fleet->active = true;
    $fleet->save();

    SyncAdapterConfig::put($fleet->id, 'url', 'https://fleet.example.test');
    SyncAdapterConfig::put($fleet->id, 'token', Crypt::encrypt('fake-token'));

    $archiveStatus = Statuslabel::factory()->archived()->create(['name' => 'Archived Reconcile '.uniqid('', true)]);
    SyncAdapterConfig::put($fleet->id, 'archive_missing_enabled', '1');
    SyncAdapterConfig::put($fleet->id, 'archive_missing_status_id', (string) $archiveStatus->id);
    SyncAdapterConfig::put($fleet->id, 'archive_missing_threshold', '3');

    return $fleet->fresh();
}

function linkExistingAsset(SyncAdapterInstance $instance, string $externalId): AssetExternalSource
{
    $asset = Asset::factory()->create();

    return AssetExternalSource::create([
        'asset_id' => $asset->id,
        'source' => $instance->slug,
        'external_id' => $externalId,
    ]);
}

test('web pull now with limit skips reconcile and leaves out-of-batch link counters alone', function () {
    $fleet = configureFleetWithArchiveMissing();
    $linkA = linkExistingAsset($fleet, '42');
    $linkB = linkExistingAsset($fleet, '99');

    // Vendor would return both, but the controller's $limit=1 short-
    // circuits after the first host. Without the fix, linkB's
    // consecutive_missing_pulls would go to 1 after this pull.
    Http::fake([
        '*/api/latest/fleet/hosts*' => Http::response([
            'hosts' => [
                ['id' => 42, 'hostname' => 'wksn-01', 'hardware_model' => 'MacBook Pro'],
                ['id' => 99, 'hostname' => 'wksn-02', 'hardware_model' => 'ThinkPad X1'],
            ],
        ]),
    ]);

    $response = $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.adapters.sync', $fleet->slug), ['limit' => 1])
        ->assertRedirect(route('settings.adapters.index', ['adapter' => $fleet->slug]));

    $fleet->refresh();
    expect((int) $linkA->fresh()->consecutive_missing_pulls)->toBe(0);
    expect((int) $linkB->fresh()->consecutive_missing_pulls)->toBe(0);
    expect($fleet->last_sync_result)->toContain('skipped because this pull was limited to 1');
});

test('web pull now without limit still runs reconcile for missing links', function () {
    $fleet = configureFleetWithArchiveMissing();
    $linkA = linkExistingAsset($fleet, '42');
    $linkB = linkExistingAsset($fleet, '99');

    // Vendor returns only A. B is legitimately missing, so reconcile
    // should bump its counter. Regression guard that the gate still
    // fires on unlimited pulls.
    Http::fake([
        '*/api/latest/fleet/hosts*' => Http::response([
            'hosts' => [
                ['id' => 42, 'hostname' => 'wksn-01', 'hardware_model' => 'MacBook Pro'],
            ],
        ]),
    ]);

    $this->actingAs(User::factory()->superuser()->create())
        ->post(route('settings.adapters.sync', $fleet->slug))
        ->assertRedirect(route('settings.adapters.index', ['adapter' => $fleet->slug]));

    expect((int) $linkA->fresh()->consecutive_missing_pulls)->toBe(0);
    expect((int) $linkB->fresh()->consecutive_missing_pulls)->toBe(1);
});

test('cli pull inventory with limit skips reconcile and leaves out-of-batch link counters alone', function () {
    $fleet = configureFleetWithArchiveMissing();
    $linkA = linkExistingAsset($fleet, '42');
    $linkB = linkExistingAsset($fleet, '99');

    Http::fake([
        '*/api/latest/fleet/hosts*' => Http::response([
            'hosts' => [
                ['id' => 42, 'hostname' => 'wksn-01', 'hardware_model' => 'MacBook Pro'],
                ['id' => 99, 'hostname' => 'wksn-02', 'hardware_model' => 'ThinkPad X1'],
            ],
        ]),
    ]);

    $this->artisan('snipeit:pull-inventory', ['adapter' => $fleet->slug, '--limit' => 1])
        ->assertExitCode(0);

    $fleet->refresh();
    expect((int) $linkA->fresh()->consecutive_missing_pulls)->toBe(0);
    expect((int) $linkB->fresh()->consecutive_missing_pulls)->toBe(0);
    expect($fleet->last_sync_result)->toContain('skipped because this pull was limited to 1');
});

test('cli pull inventory without limit still runs reconcile for missing links', function () {
    $fleet = configureFleetWithArchiveMissing();
    $linkA = linkExistingAsset($fleet, '42');
    $linkB = linkExistingAsset($fleet, '99');

    Http::fake([
        '*/api/latest/fleet/hosts*' => Http::response([
            'hosts' => [
                ['id' => 42, 'hostname' => 'wksn-01', 'hardware_model' => 'MacBook Pro'],
            ],
        ]),
    ]);

    $this->artisan('snipeit:pull-inventory', ['adapter' => $fleet->slug])
        ->assertExitCode(0);

    expect((int) $linkA->fresh()->consecutive_missing_pulls)->toBe(0);
    expect((int) $linkB->fresh()->consecutive_missing_pulls)->toBe(1);
});
