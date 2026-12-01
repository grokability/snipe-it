<?php

namespace Tests\Feature\Assets;

use App\Models\Asset;
use App\Models\User;
use Tests\TestCase;

class AssetAssigneeNormalizationTest extends TestCase
{
    public function test_clearing_assigned_to_also_clears_assigned_type_on_save(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create();

        $this->assertSame($user->id, $asset->assigned_to);
        $this->assertSame(User::class, $asset->assigned_type);

        $asset->assigned_to = null;
        $asset->save();

        $asset->refresh();
        $this->assertNull($asset->assigned_to);
        $this->assertNull($asset->assigned_type);
    }

    public function test_clearing_assigned_type_also_clears_assigned_to_on_save(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create();

        $asset->assigned_type = null;
        $asset->save();

        $asset->refresh();
        $this->assertNull($asset->assigned_to);
        $this->assertNull($asset->assigned_type);
    }

    public function test_both_populated_stays_populated(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create();

        $asset->name = 'Touched';
        $asset->save();

        $asset->refresh();
        $this->assertSame($user->id, $asset->assigned_to);
        $this->assertSame(User::class, $asset->assigned_type);
    }
}
