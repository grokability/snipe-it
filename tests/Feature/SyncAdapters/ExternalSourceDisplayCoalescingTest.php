<?php

namespace Tests\Feature\SyncAdapters;

use App\Models\Asset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * When an asset has rows from more than one sync adapter (for example
 * Apple Business Manager creates the asset and records a MAC, then
 * Kandji adopts by serial and starts reporting Last Seen, OS, and
 * OS version), the detail view and API transformer need to see every
 * field at once, not whichever adapter happened to write first.
 *
 * `$asset->display_external_source` merges across all adapter rows,
 * preferring the most-recently-updated non-null value per field.
 */
class ExternalSourceDisplayCoalescingTest extends TestCase
{
    public function test_merges_fields_across_abm_and_kandji_rows_for_the_same_asset(): void
    {
        $asset = Asset::factory()->create();

        DB::table('asset_external_sources')->insert([
            [
                'asset_id' => $asset->id,
                'source' => 'apple-business-manager',
                'external_id' => 'abm-serial-1',
                'primary_mac' => 'aa:bb:cc:dd:ee:ff',
                'os' => null,
                'os_version' => null,
                'last_seen' => null,
                'created_at' => Carbon::parse('2026-08-17 00:00:00'),
                'updated_at' => Carbon::parse('2026-08-17 00:00:00'),
            ],
            [
                'asset_id' => $asset->id,
                'source' => 'kandji',
                'external_id' => 'kandji-ext-1',
                'primary_mac' => null,
                'os' => 'macOS',
                'os_version' => '14.5',
                'last_seen' => Carbon::parse('2026-11-30 15:45:01'),
                'created_at' => Carbon::parse('2026-11-23 15:57:50'),
                'updated_at' => Carbon::parse('2026-11-30 15:45:01'),
            ],
        ]);

        $display = $asset->fresh()->display_external_source;

        $this->assertNotNull($display);
        $this->assertSame('aa:bb:cc:dd:ee:ff', $display->primary_mac);
        $this->assertSame('macOS', $display->os);
        $this->assertSame('14.5', $display->os_version);
        $this->assertSame('2026-11-30 15:45:01', $display->last_seen->toDateTimeString());
    }

    public function test_more_recent_row_wins_when_both_populate_the_same_field(): void
    {
        $asset = Asset::factory()->create();

        DB::table('asset_external_sources')->insert([
            [
                'asset_id' => $asset->id,
                'source' => 'old-adapter',
                'external_id' => 'ext-old',
                'os' => 'Monterey',
                'last_seen' => Carbon::parse('2024-06-01 00:00:00'),
                'created_at' => Carbon::parse('2024-06-01 00:00:00'),
                'updated_at' => Carbon::parse('2024-06-01 00:00:00'),
            ],
            [
                'asset_id' => $asset->id,
                'source' => 'new-adapter',
                'external_id' => 'ext-new',
                'os' => 'Sonoma',
                'last_seen' => Carbon::parse('2026-11-30 15:45:01'),
                'created_at' => Carbon::parse('2026-11-23 15:57:50'),
                'updated_at' => Carbon::parse('2026-11-30 15:45:01'),
            ],
        ]);

        $display = $asset->fresh()->display_external_source;

        $this->assertSame('Sonoma', $display->os);
        $this->assertSame('2026-11-30 15:45:01', $display->last_seen->toDateTimeString());
    }

    public function test_returns_null_when_no_adapter_rows_exist(): void
    {
        $asset = Asset::factory()->create();

        $this->assertNull($asset->display_external_source);
    }
}
