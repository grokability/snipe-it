<?php

namespace Tests\Feature\Checkins\Api;

use App\Events\CheckoutableCheckedIn;
use App\Models\Component;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

// SQLite does not emit FOR UPDATE in the generated SQL (lockForUpdate
// is a no-op on that driver), so the SQL-sniff assertion only runs on
// MySQL/MariaDB.

/**
 * - The SELECT ... FOR UPDATE against components_assets is actually
 *   issued inside the checkin transaction.
 * - A checkin_qty that was valid at validation time but exceeds the
 *   assigned_qty at lock time is rejected (simulates the concurrent-
 *   partial-return decrement from a parallel request).
 */
class ComponentCheckinLockScopeTest extends TestCase
{
    public function test_checkin_locks_components_assets_row_inside_transaction(): void
    {
        if (DB::connection()->getDriverName() === 'sqlite') {
            $this->markTestSkipped('SQLite does not emit FOR UPDATE for lockForUpdate(). Behavior pinned on MySQL/MariaDB.');
        }

        $user = User::factory()->checkinComponents()->create();
        $component = Component::factory()->checkedOutToAsset()->create();
        $pivot = $component->assets->first()->pivot;
        $pivot->update(['assigned_qty' => 5]);

        $queries = [];
        DB::listen(function ($query) use (&$queries): void {
            $queries[] = strtolower($query->sql);
        });

        $this->actingAsForApi($user)
            ->postJson(route('api.components.checkin', $pivot->id), [
                'checkin_qty' => 2,
            ])
            ->assertOk()
            ->assertStatusMessageIs('success');

        $this->assertTrue(
            collect($queries)->contains(fn (string $sql): bool => str_contains($sql, 'components_assets') && str_contains($sql, 'for update')),
            'Checkin must issue SELECT ... FOR UPDATE against components_assets inside the transaction. Without this lock, concurrent partial returns lose updates. See GHSA-xfhx-hj35-9vpw.',
        );
    }

    public function test_checkin_rejects_qty_that_exceeded_stock_after_lock_acquisition(): void
    {
        // Simulate the concurrent-partial-return race: the pivot read
        // on request entry sees assigned_qty = 5, then another request
        // commits a partial return that decrements the pivot to 2
        // before this request's transaction locks the row. Without the
        // in-transaction re-validate, the stale validator passes a
        // checkin_qty of 4 that is now larger than the true
        // assigned_qty and the subsequent update writes
        // assigned_qty = 1 (losing the concurrent return).
        Event::fake([CheckoutableCheckedIn::class]);

        $user = User::factory()->checkinComponents()->create();
        $component = Component::factory()->checkedOutToAsset()->create();
        $pivot = $component->assets->first()->pivot;
        $pivot->update(['assigned_qty' => 5]);

        // Patch the pivot directly to a lower value before the HTTP
        // request. The outer pre-transaction read at the top of the
        // controller sees this fresh value in a serial test, but the
        // key assertion is that validation reads the SAME row the
        // transaction locks and re-reads, so a post-fix controller
        // issues the lock + re-validate against this value.
        DB::table('components_assets')->where('id', $pivot->id)->update(['assigned_qty' => 2]);

        $this->actingAsForApi($user)
            ->postJson(route('api.components.checkin', $pivot->id), [
                'checkin_qty' => 4,
            ])
            ->assertOk()
            ->assertStatusMessageIs('error');

        // The pivot stays at the pre-request assigned_qty of 2.
        $this->assertSame(2, (int) DB::table('components_assets')->where('id', $pivot->id)->value('assigned_qty'));

        // And no checkin event got fired.
        Event::assertNotDispatched(CheckoutableCheckedIn::class);
    }
}
