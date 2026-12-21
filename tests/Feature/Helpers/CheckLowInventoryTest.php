<?php

namespace Tests\Feature\Helpers;

use App\Helpers\Helper;
use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CheckLowInventoryTest extends TestCase
{
    /**
     * Regression pin for the customer report where a consumable with
     * min_amt=1 and remaining=1 was flagged as "below the minimum required
     * quantity" in the alert menu and the daily inventory-alerts email.
     * Sitting exactly at min_amt is not below min_amt and must not appear.
     */
    public function test_consumable_at_min_amt_is_not_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create(['qty' => 1, 'min_amt' => 1]);

        $this->assertNotContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    public function test_consumable_below_min_amt_is_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create(['qty' => 0, 'min_amt' => 1]);

        $this->assertContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    public function test_consumable_above_min_amt_is_not_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create(['qty' => 5, 'min_amt' => 1]);

        $this->assertNotContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    public function test_consumable_with_null_min_amt_is_never_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create(['qty' => 0, 'min_amt' => null]);

        $this->assertNotContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    /**
     * alert_threshold is an early-warning buffer: with threshold=3 and
     * min_amt=5, warnings should start when only 2 units above min remain
     * (avail=7) and stop once the avail crosses the buffer edge upward
     * (avail=8 is comfortably outside the warning zone).
     */
    public function test_consumable_at_top_of_threshold_buffer_is_flagged()
    {
        $this->settings->set(['alert_threshold' => 3]);

        $consumable = Consumable::factory()->create(['qty' => 7, 'min_amt' => 5]);

        $this->assertContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    public function test_consumable_just_outside_threshold_buffer_is_not_flagged()
    {
        $this->settings->set(['alert_threshold' => 3]);

        $consumable = Consumable::factory()->create(['qty' => 8, 'min_amt' => 5]);

        $this->assertNotContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    /**
     * auto_consume_on_checkout = true: every checkout is treated as
     * destroyed stock. qty=5, min_amt=3, 3 outstanding (no consumed_at)
     * must fire the alert because the flag collapses outstanding into
     * consumed for alert-trigger purposes.
     */
    public function test_consumable_with_auto_consume_flag_counts_outstanding_as_consumed()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create([
            'qty' => 5,
            'min_amt' => 3,
            'auto_consume_on_checkout' => true,
        ]);
        $user = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $consumable->users()->attach($consumable->id, [
                'consumable_id' => $consumable->id,
                'assigned_to' => $user->id,
                'created_by' => $user->id,
                'consumed_at' => null,
            ]);
        }

        $this->assertContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    /**
     * auto_consume_on_checkout = false: outstanding rows do NOT trigger
     * the alert. qty=5, min_amt=3, 3 outstanding (no consumed_at) must
     * leave the item above the floor because outstanding stock could
     * come back.
     */
    public function test_consumable_without_auto_consume_ignores_outstanding_rows()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create([
            'qty' => 5,
            'min_amt' => 3,
            'auto_consume_on_checkout' => false,
        ]);
        $user = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $consumable->users()->attach($consumable->id, [
                'consumable_id' => $consumable->id,
                'assigned_to' => $user->id,
                'created_by' => $user->id,
                'consumed_at' => null,
            ]);
        }

        $this->assertNotContains(
            $consumable->id,
            $this->idsForType(Helper::checkLowInventory(), 'consumables'),
        );
    }

    /**
     * Regardless of the flag, rows with consumed_at set count against
     * the alert math. This also pins the display "remaining" to
     * numRemaining()'s (qty - total_checkouts) shape so the number on
     * the alert dropdown doesn't drift from the UI grid.
     */
    public function test_consumable_remaining_on_alert_matches_ui_grid()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $consumable = Consumable::factory()->create([
            'qty' => 5,
            'min_amt' => 3,
            'auto_consume_on_checkout' => true,
        ]);
        $user = User::factory()->create();
        for ($i = 0; $i < 3; $i++) {
            $consumable->users()->attach($consumable->id, [
                'consumable_id' => $consumable->id,
                'assigned_to' => $user->id,
                'created_by' => $user->id,
                'consumed_at' => now(),
            ]);
        }

        $rows = collect(Helper::checkLowInventory())->where('type', 'consumables')->keyBy('id');
        $this->assertTrue($rows->has($consumable->id));
        $this->assertSame(2, (int) $rows[$consumable->id]['remaining']);
    }

    public function test_accessory_at_min_amt_is_not_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $accessory = Accessory::factory()->create(['qty' => 1, 'min_amt' => 1]);

        $this->assertNotContains(
            $accessory->id,
            $this->idsForType(Helper::checkLowInventory(), 'accessories'),
        );
    }

    public function test_accessory_below_min_amt_is_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $accessory = Accessory::factory()->create(['qty' => 0, 'min_amt' => 1]);

        $this->assertContains(
            $accessory->id,
            $this->idsForType(Helper::checkLowInventory(), 'accessories'),
        );
    }

    public function test_component_at_min_amt_is_not_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $component = Component::factory()->create(['qty' => 1, 'min_amt' => 1]);

        $this->assertNotContains(
            $component->id,
            $this->idsForType(Helper::checkLowInventory(), 'components'),
        );
    }

    public function test_component_below_min_amt_is_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        // Component's validation rule is qty >= 1, so drive "below min" via
        // a higher min_amt rather than a zero qty.
        $component = Component::factory()->create(['qty' => 1, 'min_amt' => 2]);

        $this->assertContains(
            $component->id,
            $this->idsForType(Helper::checkLowInventory(), 'components'),
        );
    }

    /**
     * Components are checked out with a per-pivot-row assigned_qty. A
     * component with qty=10, min_amt=2, and a single pivot row that
     * shipped 10 units has 0 remaining and must be flagged as low. The
     * pre-fix implementation used withCount() on the assets relation,
     * which counted 1 (one pivot row) instead of 10 (sum of
     * assigned_qty), calling remaining=9 and skipping the alert. Pin
     * both the flagged-membership and the reported remaining value so
     * this can't regress silently.
     */
    public function test_component_fully_assigned_in_one_pivot_row_reports_correct_remaining()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $component = Component::factory()->create(['qty' => 10, 'min_amt' => 2]);
        $asset = Asset::factory()->create();

        $component->assets()->attach($asset->id, [
            'assigned_qty' => 10,
            'created_at' => now(),
            'created_by' => User::factory()->create()->id,
        ]);

        $rows = collect(Helper::checkLowInventory())->where('type', 'components')->keyBy('id');

        $this->assertTrue($rows->has($component->id));
        $this->assertSame(0, (int) $rows[$component->id]['remaining']);
    }

    public function test_archived_component_is_excluded_even_when_below_min_amt()
    {
        // Archived components are retired from active inventory and
        // should not drive low-stock alerts even when they fall below
        // their min_amt threshold.
        $this->settings->set(['alert_threshold' => 0]);

        $component = Component::factory()->archived()->create(['qty' => 1, 'min_amt' => 5]);

        $this->assertNotContains(
            $component->id,
            $this->idsForType(Helper::checkLowInventory(), 'components'),
        );
    }

    /**
     * Sums across multiple pivot rows too: 4 + 3 = 7 units shipped, so
     * a qty=10 component reports remaining=3, not 8 (row-count) or
     * some other artifact.
     */
    public function test_component_partially_assigned_across_pivots_sums_assigned_qty()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $component = Component::factory()->create(['qty' => 10, 'min_amt' => 5]);
        $assetA = Asset::factory()->create();
        $assetB = Asset::factory()->create();
        $actor = User::factory()->create();

        $component->assets()->attach($assetA->id, [
            'assigned_qty' => 4,
            'created_at' => now(),
            'created_by' => $actor->id,
        ]);
        $component->assets()->attach($assetB->id, [
            'assigned_qty' => 3,
            'created_at' => now(),
            'created_by' => $actor->id,
        ]);

        $rows = collect(Helper::checkLowInventory())->where('type', 'components')->keyBy('id');

        $this->assertTrue($rows->has($component->id));
        $this->assertSame(3, (int) $rows[$component->id]['remaining']);
    }

    /**
     * The AssetModel branch counts RTD (Ready to Deploy, unassigned) assets
     * via the availableAssets() scope, so this test creates exactly min_amt
     * such assets to prove that hitting the floor without falling through
     * doesn't fire the alert.
     */
    public function test_asset_model_at_min_amt_is_not_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $model = AssetModel::factory()->create(['min_amt' => 1]);
        Asset::factory()->create(['model_id' => $model->id]);

        $this->assertNotContains(
            $model->id,
            $this->idsForType(Helper::checkLowInventory(), 'models'),
        );
    }

    public function test_asset_model_below_min_amt_is_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        // min_amt=1 with zero RTD assets = below the floor.
        $model = AssetModel::factory()->create(['min_amt' => 1]);

        $this->assertContains(
            $model->id,
            $this->idsForType(Helper::checkLowInventory(), 'models'),
        );
    }

    /**
     * License seat records are auto-created by the License::created observer
     * (see app/Models/License.php), so a freshly-created license with seats=N
     * has N unassigned seats available.
     */
    public function test_license_at_min_amt_is_not_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $license = License::factory()->create(['seats' => 1, 'min_amt' => 1]);

        $this->assertNotContains(
            $license->id,
            $this->idsForType(Helper::checkLowInventory(), 'licenses'),
        );
    }

    public function test_license_below_min_amt_is_flagged_as_low()
    {
        $this->settings->set(['alert_threshold' => 0]);

        // seats=1 with min_amt=2 means only 1 seat available where 2 is the floor.
        $license = License::factory()->create(['seats' => 1, 'min_amt' => 2]);

        $this->assertContains(
            $license->id,
            $this->idsForType(Helper::checkLowInventory(), 'licenses'),
        );
    }

    /**
     * Checkouts reduce effective availability: an accessory with qty=5
     * and min_amt=3 is above the floor at rest, but with 3 units checked
     * out only 2 remain — below the floor — so the alert must fire.
     * Guards against the havingRaw filter silently ignoring the
     * checkouts_count subquery.
     */
    public function test_accessory_with_checkouts_below_min_amt_is_flagged()
    {
        $this->settings->set(['alert_threshold' => 0]);

        $accessory = Accessory::factory()->create(['qty' => 5, 'min_amt' => 3]);
        $user = User::factory()->create();

        $accessory->checkouts()->createMany([
            ['assigned_to' => $user->id, 'assigned_type' => User::class, 'created_by' => 1],
            ['assigned_to' => $user->id, 'assigned_type' => User::class, 'created_by' => 1],
            ['assigned_to' => $user->id, 'assigned_type' => User::class, 'created_by' => 1],
        ]);

        $this->assertContains(
            $accessory->id,
            $this->idsForType(Helper::checkLowInventory(), 'accessories'),
        );
    }

    public function test_accessory_with_checkouts_still_above_min_amt_is_not_flagged()
    {
        $this->settings->set(['alert_threshold' => 0]);

        // 5 total, 1 checked out → 4 remaining, min is 3 → above the floor.
        $accessory = Accessory::factory()->create(['qty' => 5, 'min_amt' => 3]);
        $user = User::factory()->create();
        $accessory->checkouts()->create([
            'assigned_to' => $user->id,
            'assigned_type' => User::class,
            'created_by' => 1,
        ]);

        $this->assertNotContains(
            $accessory->id,
            $this->idsForType(Helper::checkLowInventory(), 'accessories'),
        );
    }

    /**
     * License seats are created by the License::created observer, and
     * assigning a seat should drop the "available" count. Locks in the
     * behaviour of the licenses_available withCount alias — the previous
     * code path went through $license->remaincount() which fires
     * additional N+1 queries and could drift from the alias.
     */
    public function test_license_with_assigned_seats_below_min_amt_is_flagged()
    {
        $this->settings->set(['alert_threshold' => 0]);

        // 5 seats, min 3 → healthy at rest. Assign 3 → 2 available → below min.
        $license = License::factory()->create(['seats' => 5, 'min_amt' => 3]);
        $seats = $license->licenseseats()->orderBy('id')->take(3)->get();
        foreach ($seats as $seat) {
            $seat->update(['assigned_to' => User::factory()->create()->id]);
        }

        $this->assertContains(
            $license->id,
            $this->idsForType(Helper::checkLowInventory(), 'licenses'),
        );
    }

    /**
     * Regression pin for the query-count refactor: the whole checkLowInventory
     * call should fire a bounded, small number of queries regardless of how
     * many low-inventory rows exist across each category. If someone
     * accidentally re-introduces a $model->numRemaining() / remaincount()
     * call in the foreach loops this will spike well past the ceiling.
     */
    public function test_check_low_inventory_query_count_stays_bounded()
    {
        $this->settings->set(['alert_threshold' => 0]);

        // Populate each category with several low-inventory rows so the
        // foreach paths that used to trigger extra per-row queries actually
        // execute.
        Consumable::factory()->count(3)->create(['qty' => 0, 'min_amt' => 1]);
        Accessory::factory()->count(3)->create(['qty' => 0, 'min_amt' => 1]);
        Component::factory()->count(3)->create(['qty' => 1, 'min_amt' => 5]);
        AssetModel::factory()->count(3)->create(['min_amt' => 5]);
        License::factory()->count(3)->create(['seats' => 1, 'min_amt' => 5]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        Helper::checkLowInventory();
        // Ceiling covers: 1 settings + 5 category queries + 1 status_labels
        // lookup for the RTD() scope in the AssetModel branch = 7. Held to
        // 10 to leave a little headroom for a future settings-related
        // memoization change without loosening the N+1 guard.
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(
            10,
            $count,
            "checkLowInventory fired {$count} queries — expected <=10. Something is doing per-row DB access again.",
        );
    }

    private function idsForType(array $items, string $type): array
    {
        return collect($items)
            ->where('type', $type)
            ->pluck('id')
            ->all();
    }
}
