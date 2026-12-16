<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\ListLicensesTool;
use App\Models\Category;
use App\Models\License;
use App\Models\Manufacturer;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use Tests\TestCase;

class ListLicensesToolTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->actingAs(User::factory()->viewLicenses()->create());
    }

    private function handle(array $args = []): ResponseFactory
    {
        return (new ListLicensesTool)->handle(new Request($args));
    }

    public function test_returns_total_licenses_and_pagination_metadata()
    {
        License::factory()->count(3)->create();

        $content = $this->handle()->getStructuredContent();

        $this->assertArrayHasKey('total', $content);
        $this->assertArrayHasKey('licenses', $content);
        $this->assertArrayHasKey('limit', $content);
        $this->assertArrayHasKey('offset', $content);
        $this->assertGreaterThanOrEqual(3, $content['total']);
    }

    public function test_each_license_includes_key_fields()
    {
        License::factory()->create();

        $content = $this->handle()->getStructuredContent();

        $license = $content['licenses'][0];
        $this->assertArrayHasKey('id', $license);
        $this->assertArrayHasKey('name', $license);
        $this->assertArrayHasKey('seats', $license);
        $this->assertArrayHasKey('free_seats', $license);
        $this->assertArrayHasKey('category', $license);
    }

    public function test_limit_controls_number_of_results_returned()
    {
        License::factory()->count(10)->create();

        $content = $this->handle(['limit' => 3])->getStructuredContent();

        $this->assertCount(3, $content['licenses']);
        $this->assertGreaterThan(3, $content['total']);
    }

    public function test_offset_skips_results_for_pagination()
    {
        License::factory()->count(10)->create();

        $page1 = $this->handle(['limit' => 4, 'offset' => 0])->getStructuredContent();
        $page2 = $this->handle(['limit' => 4, 'offset' => 4])->getStructuredContent();

        $ids1 = array_column($page1['licenses'], 'id');
        $ids2 = array_column($page2['licenses'], 'id');

        $this->assertEmpty(array_intersect($ids1, $ids2));
    }

    public function test_search_matches_on_name()
    {
        $target = License::factory()->create(['name' => 'UniqueLicenseXYZ']);
        License::factory()->create(['name' => 'Something Else']);

        $content = $this->handle(['search' => 'UniqueLicenseXYZ'])->getStructuredContent();
        $ids = array_column($content['licenses'], 'id');

        $this->assertContains($target->id, $ids);
    }

    public function test_filters_by_category_id()
    {
        $category = Category::factory()->create(['category_type' => 'license']);
        $matching = License::factory()->create(['category_id' => $category->id]);
        $other = License::factory()->create();

        $content = $this->handle(['category_id' => $category->id])->getStructuredContent();
        $ids = array_column($content['licenses'], 'id');

        $this->assertContains($matching->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_filters_by_manufacturer_id()
    {
        $manufacturer = Manufacturer::factory()->create();
        $matching = License::factory()->create(['manufacturer_id' => $manufacturer->id]);
        $other = License::factory()->create(['manufacturer_id' => null]);

        $content = $this->handle(['manufacturer_id' => $manufacturer->id])->getStructuredContent();
        $ids = array_column($content['licenses'], 'id');

        $this->assertContains($matching->id, $ids);
        $this->assertNotContains($other->id, $ids);
    }

    public function test_returns_error_when_user_lacks_permission()
    {
        $this->actingAs(User::factory()->create());

        $this->assertTrue($this->handle()->responses()->first()->isError());
    }

    public function test_expiring_within_days_filters_to_license_window()
    {
        $soon = License::factory()->create(['name' => 'Soon', 'expiration_date' => now()->addDays(10)->toDateString()]);
        $later = License::factory()->create(['name' => 'Later', 'expiration_date' => now()->addDays(90)->toDateString()]);

        $content = $this->handle(['expiring_within_days' => 30])->getStructuredContent();
        $names = array_column($content['licenses'], 'name');

        $this->assertContains('Soon', $names);
        $this->assertNotContains('Later', $names);
    }

    public function test_filter_payload_forwards_to_text_search()
    {
        $match = License::factory()->create(['name' => 'Office Enterprise 365']);
        License::factory()->create(['name' => 'Unrelated License']);

        $content = $this->handle(['filter' => ['name' => 'Office']])->getStructuredContent();
        $names = array_column($content['licenses'], 'name');

        $this->assertContains('Office Enterprise 365', $names);
    }

    public function test_viewer_without_viewkeys_cannot_oracle_serial_through_filter(): void
    {
        $target = License::factory()->create([
            'name' => 'OracleTarget-' . now()->timestamp,
            'serial' => 'SERIAL-SENTINEL-ABCXYZ',
        ]);
        License::factory()->create(['name' => 'Decoy', 'serial' => 'DECOY-KEY-12345']);

        $hitCandidate = $this->handle(['filter' => ['serial' => 'SERIAL-SENTINEL-ABC']])->getStructuredContent();
        $missCandidate = $this->handle(['filter' => ['serial' => 'ZZZZ-NOT-A-REAL-KEY']])->getStructuredContent();

        $this->assertSame(
            $missCandidate['total'],
            $hitCandidate['total'],
            'A licenses.view-only caller must not see different totals between a serial substring that matches and one that does not. Equal totals means the oracle is closed.'
        );

        // Non-serial filter still works for the same caller.
        $byName = $this->handle(['filter' => ['name' => $target->name]])->getStructuredContent();
        $this->assertGreaterThan(0, $byName['total']);
    }

    public function test_viewer_without_viewkeys_cannot_oracle_serial_through_free_text_search(): void
    {
        // Free-text search hits the same TextSearch path. After the
        // fix, the serial column is not in the OR-ed set, so a serial-
        // matching search term returns the same total as a non-matching
        // one (both effectively empty since neither matches other
        // searchable columns).
        License::factory()->create([
            'name' => 'FreeTextTarget-' . now()->timestamp,
            'serial' => 'FREESEARCH-SENTINEL-999',
        ]);

        $hitCandidate = $this->handle(['search' => 'FREESEARCH-SENTINEL'])->getStructuredContent();
        $missCandidate = $this->handle(['search' => 'ZZZZ-NOPE-NOT-HERE'])->getStructuredContent();

        $this->assertSame(
            $missCandidate['total'],
            $hitCandidate['total'],
            'Free-text search must not reveal licenses.serial membership through the row count.'
        );
    }

    public function test_viewer_with_viewkeys_can_search_on_serial(): void
    {
        $this->actingAs(User::factory()->viewLicenses()->viewKeysLicenses()->create());

        $target = License::factory()->create([
            'name' => 'KeysTarget-' . now()->timestamp,
            'serial' => 'KEYS-SENTINEL-777',
        ]);
        License::factory()->create(['name' => 'Decoy', 'serial' => 'OTHER-KEY']);

        $hit = $this->handle(['filter' => ['serial' => 'KEYS-SENTINEL']])->getStructuredContent();
        $names = array_column($hit['licenses'], 'name');
        $this->assertContains($target->name, $names, 'A viewer holding licenses.keys must still be able to search by serial.');
    }

    public function test_response_includes_lifecycle_fields_and_notes()
    {
        $license = License::factory()->create(['name' => 'Marker License', 'seats' => 25]);

        $content = $this->handle(['limit' => 500])->getStructuredContent();
        $row = collect($content['licenses'])->firstWhere('name', 'Marker License');

        $this->assertNotNull($row);
        $this->assertArrayHasKey('seats', $row);
        $this->assertArrayHasKey('free_seats', $row);
        $this->assertArrayHasKey('expiration_date', $row);
        $this->assertArrayHasKey('termination_date', $row);
        $this->assertArrayHasKey('maintained', $row);
        $this->assertArrayHasKey('reassignable', $row);
        $this->assertArrayHasKey('notes', $row);
    }
}
