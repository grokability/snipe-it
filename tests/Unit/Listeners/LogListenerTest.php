<?php

namespace Tests\Unit\Listeners;

use App\Events\CheckoutableCheckedOut;
use App\Listeners\CheckoutableCheckedOutLogCheckout;
use App\Models\Asset;
use App\Models\User;
use Tests\TestCase;

class LogListenerTest extends TestCase
{
    public function test_checkout_event_reuses_the_saved_log_without_writing_another(): void
    {
        $asset = Asset::factory()->create();
        $checkedOutTo = User::factory()->create();
        $checkedOutBy = User::factory()->create();

        // Simply to ensure `created_by` is set in the action log
        $this->actingAs($checkedOutBy);

        $log = $asset->logCheckout('A simple note...', $checkedOutTo);

        (new CheckoutableCheckedOutLogCheckout)->handle(new CheckoutableCheckedOut(
            $asset,
            $checkedOutTo,
            $checkedOutBy,
            'A simple note...',
        ));

        $this->assertHasTheseActionLogs($asset, ['create', 'checkout']);

        $this->assertDatabaseHas('action_logs', [
            'action_type' => 'checkout',
            'created_by' => $checkedOutBy->id,
            'target_id' => $checkedOutTo->id,
            'target_type' => User::class,
            'item_id' => $asset->id,
            'item_type' => Asset::class,
            'note' => 'A simple note...',
        ]);
    }
}
