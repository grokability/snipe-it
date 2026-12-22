<?php

namespace Tests\Feature\Api\UnacceptedAcceptances;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UnacceptedAcceptancesSortTest extends TestCase
{
    private function sortedIds(string $sort, string $order): array
    {
        $json = $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => $sort, 'order' => $order]))
            ->assertOk()
            ->json();

        return array_map(fn (array $row) => (int) $row['id'], $json['rows']);
    }

    #[Test]
    public function sorts_by_checkout_date(): void
    {
        $older = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create(['created_at' => now()->subDays(5)]);
        $newer = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create(['created_at' => now()->subDay()]);

        $this->assertSame([$older->id, $newer->id], $this->sortedIds('created_at', 'asc'));
        $this->assertSame([$newer->id, $older->id], $this->sortedIds('created_at', 'desc'));
        $this->assertSame([$newer->id, $older->id], $this->sortedIds('days_pending', 'asc'));
    }

    #[Test]
    public function sorts_by_asset_tag(): void
    {
        $tagB = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(Asset::factory()->create(['asset_tag' => 'TAG-B']), 'checkoutable')->create();
        $tagA = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(Asset::factory()->create(['asset_tag' => 'TAG-A']), 'checkoutable')->create();

        $this->assertSame([$tagA->id, $tagB->id], $this->sortedIds('asset_tag', 'asc'));
        $this->assertSame([$tagB->id, $tagA->id], $this->sortedIds('asset_tag', 'desc'));
    }

    #[Test]
    public function sorts_by_item_name_across_item_types(): void
    {
        $asset = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(Asset::factory()->create(['name' => 'Bravo']), 'checkoutable')->create();
        $accessory = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => Accessory::class,
            'checkoutable_id' => Accessory::factory()->create(['name' => 'Charlie'])->id,
        ]);
        $license = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => LicenseSeat::class,
            'checkoutable_id' => LicenseSeat::factory()->for(License::factory()->create(['name' => 'Alpha']))->create()->id,
        ]);

        $this->assertSame([$license->id, $asset->id, $accessory->id], $this->sortedIds('item.name', 'asc'));
    }

    #[Test]
    public function sorts_by_assigned_user_name(): void
    {
        $zed = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(User::factory()->create(['first_name' => 'Zed', 'last_name' => 'Smith']), 'assignedTo')->create();
        $amy = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(User::factory()->create(['first_name' => 'Amy', 'last_name' => 'Jones']), 'assignedTo')->create();

        $this->assertSame([$amy->id, $zed->id], $this->sortedIds('target.name', 'asc'));
    }
}
