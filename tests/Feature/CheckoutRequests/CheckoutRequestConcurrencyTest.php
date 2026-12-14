<?php

namespace Tests\Feature\CheckoutRequests;

use App\Actions\CheckoutRequests\CreateCheckoutRequestAction;
use App\Exceptions\DuplicateCheckoutRequest;
use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CreateCheckoutRequestAction previously checked
 * $requestable->isRequestedBy($user) outside any lock and then entered
 * a transaction that inserted the request row. Two concurrent POSTs
 * could both observe "no active request" and both insert, duplicating
 * the pending row and double-counting every downstream aggregator that
 * reasons in terms of "one open row per (user, item) pair."
 *
 * The fix moves the duplicate check inside a SELECT ... FOR UPDATE
 * against the requestable row, so concurrent requesters serialize on
 * that row lock and only one insert succeeds.
 *
 * SQLite does not enforce row locks the way MySQL / MariaDB do, so we
 * assert on the code-path indicators instead of a real concurrent race.
 */
class CheckoutRequestConcurrencyTest extends TestCase
{
    public function test_duplicate_check_runs_inside_the_locked_transaction(): void
    {
        $this->markIncompleteIfSqlite('SQLite grammar drops FOR UPDATE on compile, cannot observe the lock in the query log.');

        $requester = User::factory()->create();
        $this->actingAs($requester);

        $asset = Asset::factory()->requestable()->create();

        DB::enableQueryLog();
        DB::flushQueryLog();

        (new CreateCheckoutRequestAction)->run($asset, $requester, 1, null, null, null);

        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $sawBegin = false;
        $sawLock = false;
        $sawCommit = false;
        foreach ($queries as $q) {
            $sql = strtolower($q['query']);
            if (str_contains($sql, 'begin') || str_contains($sql, 'savepoint') || str_contains($sql, 'start transaction')) {
                $sawBegin = true;
            }
            if ($sawBegin && ! $sawCommit && str_contains($sql, 'for update') && str_contains($sql, 'assets')) {
                $sawLock = true;
            }
            if (str_contains($sql, 'commit')) {
                $sawCommit = true;
            }
        }

        $this->assertTrue($sawLock, 'SELECT ... FOR UPDATE on the requestable must run inside the create-request transaction');
    }

    public function test_sequential_second_request_is_rejected_as_duplicate(): void
    {
        // The existing single-threaded dedupe behavior stays intact after
        // the lock move. Two back-to-back calls for the same (user, asset)
        // still produce exactly one pending row.
        $requester = User::factory()->create();
        $this->actingAs($requester);
        $asset = Asset::factory()->requestable()->create();

        $action = new CreateCheckoutRequestAction;
        $action->run($asset, $requester, 1, null, null, null);

        $this->expectException(DuplicateCheckoutRequest::class);
        $action->run($asset, $requester, 1, null, null, null);
    }
}
