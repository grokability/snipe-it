<?php

namespace Tests\Feature\Console;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class FixupAssignedToAssignedTypeTest extends TestCase
{
    public function test_empty_assigned_type()
    {
        $asset = Asset::factory()->create();
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $asset->checkOut($user, $admin);
        // Raw write to simulate historical data corruption. The Asset
        // model's NormalizesPolymorphicAssignee mutator prevents new
        // writes from producing this shape, but rows already in this
        // state from pre-fix code paths are what this command repairs.
        DB::table('assets')
            ->where('id', $asset->id)
            ->update(['assigned_type' => null]);

        $this->artisan('snipeit:assigned-to-fixup --debug')->assertExitCode(0);

        $this->assertEquals(User::class, $asset->fresh()->assigned_type);
    }

    public function test_invalid_assigned_to()
    {
        $this->markTestIncomplete();
        $asset = Asset::factory()->create();
        $user = User::factory()->create();
        $admin = User::factory()->admin()->create();

        $asset->checkOut($user, $admin);
        $asset->assigned_type = null;
        $asset->assigned_to = null;
        $asset->saveOrFail(); // *should* generate a 'checkin'?

        $asset->assigned_to = $user->id; // incorrectly mark asset as partially checked-out
        $asset->saveOrFail();

        $this->artisan('snipeit:assigned-to-fixup --debug')->assertExitCode(0);

        $this->assertNull($asset->fresh()->assigned_to);
    }
}
