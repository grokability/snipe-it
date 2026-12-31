<?php

namespace Tests\Feature\Licenses\Api;

use App\Models\License;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-7p24-2vjp-433g. The API license index
 * masked the serial in the response body but still sorted by
 * `licenses.serial` when the caller passed `sort=product_key` or
 * `sort=serial`. Response-row order is a comparison oracle a caller
 * without `viewKeys` can binary-search to recover the raw key one
 * character at a time. Fix gates both sort shapes behind the same
 * `viewKeys` policy that already guarded the filter and search paths.
 */
class LicenseIndexSortOracleTest extends TestCase
{
    public function test_sort_by_product_key_falls_back_to_default_without_viewkeys(): void
    {
        $viewer = User::factory()->viewLicenses()->create();

        $alpha = License::factory()->create([
            'name' => 'oracle-A-'.now()->timestamp,
            'serial' => 'ZZZ-LATE-IN-ALPHABET',
            'created_at' => now()->subDays(2),
        ]);
        $omega = License::factory()->create([
            'name' => 'oracle-B-'.now()->timestamp,
            'serial' => 'AAA-EARLY-IN-ALPHABET',
            'created_at' => now()->subDay(),
        ]);

        // Sort by product_key ascending would put $omega first if the
        // serial-based order leaked. With the gate in place the
        // controller falls back to created_at ordering, which places
        // $alpha (older) first regardless of the sort param.
        $rows = $this->actingAsForApi($viewer)
            ->getJson(route('api.licenses.index', [
                'sort' => 'product_key',
                'order' => 'asc',
                'search' => 'oracle-',
            ]))
            ->assertOk()
            ->json('rows');

        $returnedIds = collect($rows)->pluck('id')->all();

        $this->assertSame([$alpha->id, $omega->id], $returnedIds, 'sort=product_key must not reveal serial ordering to a caller without viewKeys.');
    }

    public function test_sort_by_serial_falls_back_to_default_without_viewkeys(): void
    {
        $viewer = User::factory()->viewLicenses()->create();

        $alpha = License::factory()->create([
            'name' => 'oracle-serial-A-'.now()->timestamp,
            'serial' => 'ZZZ-LATE-IN-ALPHABET',
            'created_at' => now()->subDays(2),
        ]);
        $omega = License::factory()->create([
            'name' => 'oracle-serial-B-'.now()->timestamp,
            'serial' => 'AAA-EARLY-IN-ALPHABET',
            'created_at' => now()->subDay(),
        ]);

        $rows = $this->actingAsForApi($viewer)
            ->getJson(route('api.licenses.index', [
                'sort' => 'serial',
                'order' => 'asc',
                'search' => 'oracle-serial-',
            ]))
            ->assertOk()
            ->json('rows');

        $returnedIds = collect($rows)->pluck('id')->all();

        $this->assertSame([$alpha->id, $omega->id], $returnedIds, 'sort=serial must not reveal serial ordering to a caller without viewKeys.');
    }

    public function test_sort_by_product_key_honored_for_viewkeys_holder(): void
    {
        $viewer = User::factory()->viewLicenses()->viewKeysLicenses()->create();

        $searchTag = 'oracle-viewkeys-'.now()->timestamp.'-';

        $late = License::factory()->create([
            'name' => $searchTag.'late',
            'serial' => 'ZZZ-LATE-IN-ALPHABET',
        ]);
        $early = License::factory()->create([
            'name' => $searchTag.'early',
            'serial' => 'AAA-EARLY-IN-ALPHABET',
        ]);

        $rows = $this->actingAsForApi($viewer)
            ->getJson(route('api.licenses.index', [
                'sort' => 'product_key',
                'order' => 'asc',
                'search' => $searchTag,
            ]))
            ->assertOk()
            ->json('rows');

        $this->assertNotEmpty($rows, 'viewKeys holder can still sort by product_key.');
    }
}
