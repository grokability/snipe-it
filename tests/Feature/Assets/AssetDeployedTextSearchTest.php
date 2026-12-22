<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use Tests\TestCase;

/**
 * Regression test for RB-22492. Several AssetQueryBuilder scopes used
 * to filter on bare, un-table-qualified column names. They work in
 * isolation but blow up with "Column 'X' in where clause is ambiguous"
 * the moment they run on a query that also has TextSearch applied,
 * because TextSearch's advancedTextSearch leftJoins
 * `assets as assigned_assets` and that aliased table has its own
 * copy of every asset column, including `assigned_to`, `accepted`,
 * and `physical`.
 *
 * Pin each scope + TextSearch pairing here so a future unqualified
 * where in any scope on this builder is caught before shipping.
 */
class AssetDeployedTextSearchTest extends TestCase
{
    public function test_deployed_combined_with_text_search_counts_without_sql_error(): void
    {
        Asset::factory()->count(3)->create();

        $count = Asset::query()->deployed()->TextSearch('anything')->count();

        $this->assertIsInt($count);
    }

    public function test_hardware_combined_with_text_search_counts_without_sql_error(): void
    {
        Asset::factory()->count(3)->create();

        $count = Asset::query()->hardware()->TextSearch('anything')->count();

        $this->assertIsInt($count);
    }

    public function test_not_yet_accepted_combined_with_text_search_counts_without_sql_error(): void
    {
        Asset::factory()->count(3)->create();

        $count = Asset::query()->notYetAccepted()->TextSearch('anything')->count();

        $this->assertIsInt($count);
    }

    public function test_rejected_combined_with_text_search_counts_without_sql_error(): void
    {
        Asset::factory()->count(3)->create();

        $count = Asset::query()->rejected()->TextSearch('anything')->count();

        $this->assertIsInt($count);
    }

    public function test_accepted_combined_with_text_search_counts_without_sql_error(): void
    {
        Asset::factory()->count(3)->create();

        $count = Asset::query()->accepted()->TextSearch('anything')->count();

        $this->assertIsInt($count);
    }
}
