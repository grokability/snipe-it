<?php

namespace Tests\Feature\Console\Commands;

use App\Models\Asset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DedupeAssetsTest extends TestCase
{
    public function test_keeps_the_checked_out_asset_over_a_newer_empty_duplicate()
    {
        $user = User::factory()->create();
        $original = Asset::factory()->create();
        $original->checkOut($user, User::factory()->admin()->create());
        $duplicate = Asset::factory()->create(['company_id' => $original->company_id]);
        // Raw write: validation does not allow a second asset with the same tag
        DB::table('assets')->where('id', $duplicate->id)->update(['asset_tag' => $original->asset_tag]);

        $this->artisan('snipeit:dedupe-assets')->assertExitCode(0);

        $this->assertNotSoftDeleted($original);
        $this->assertSoftDeleted($duplicate);
        $this->assertEquals($user->id, $original->fresh()->assigned_to);
    }
}
