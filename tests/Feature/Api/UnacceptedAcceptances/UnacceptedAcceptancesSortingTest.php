<?php

namespace Tests\Feature\Api\UnacceptedAcceptances;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UnacceptedAcceptancesSortingTest extends TestCase
{
    private function act(): self
    {
        return $this->actingAsForApi(User::factory()->superuser()->create());
    }

    private function acceptanceIdsFromResponse(array $json): array
    {
        return array_map(fn (array $row) => (int) $row['id'], $json['rows']);
    }

    private function pendingAcceptanceFor(Asset|Accessory $item, array $attributes = []): CheckoutAcceptance
    {
        return CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($item, 'checkoutable')
            ->create($attributes);
    }

    #[Test]
    public function default_order_is_newest_checkout_first(): void
    {
        $oldest = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDays(3)],
        );
        $newest = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDay()],
        );
        $middle = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDays(2)],
        );

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index'))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$newest->id, $middle->id, $oldest->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }

    #[Test]
    public function sorting_by_created_at_ascending_returns_oldest_first(): void
    {
        $newest = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDay()],
        );
        $oldest = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDays(3)],
        );

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => 'created_at', 'order' => 'asc']))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$oldest->id, $newest->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }

    #[Test]
    public function sorting_by_asset_tag_orders_by_the_assets_tag(): void
    {
        $zeta = $this->pendingAcceptanceFor(
            Asset::factory()->create(['asset_tag' => 'ZZZ-900']),
        );
        $alpha = $this->pendingAcceptanceFor(
            Asset::factory()->create(['asset_tag' => 'AAA-100']),
        );

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => 'asset_tag', 'order' => 'asc']))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$alpha->id, $zeta->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }

    #[Test]
    public function sorting_by_item_name_orders_across_checkoutable_types(): void
    {
        $zeta = $this->pendingAcceptanceFor(
            Asset::factory()->create(['name' => 'Zeta Workstation']),
        );
        $alpha = $this->pendingAcceptanceFor(
            Accessory::factory()->create(['name' => 'Alpha Keyboard']),
        );

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => 'item.name', 'order' => 'asc']))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$alpha->id, $zeta->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }

    #[Test]
    public function sorting_by_target_name_orders_by_assignee_name(): void
    {
        $zeta = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(User::factory()->create(['first_name' => 'Zoe', 'last_name' => 'Zephyr']), 'assignedTo')
            ->create();
        $alpha = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(User::factory()->create(['first_name' => 'Amy', 'last_name' => 'Adams']), 'assignedTo')
            ->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => 'target.name', 'order' => 'asc']))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$alpha->id, $zeta->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }

    #[Test]
    public function sorting_by_days_pending_descending_puts_the_oldest_checkout_first(): void
    {
        // days_pending is derived from created_at, so most-pending
        // first is the oldest checkout first — the opposite direction
        // of sorting created_at itself descending.
        $recent = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDay()],
        );
        $stale = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDays(10)],
        );

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => 'days_pending', 'order' => 'desc']))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$stale->id, $recent->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }

    #[Test]
    public function an_unrecognized_sort_field_falls_back_to_newest_first(): void
    {
        $oldest = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDays(3)],
        );
        $newest = $this->pendingAcceptanceFor(
            Asset::factory()->create(),
            ['created_at' => now()->subDay()],
        );

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['sort' => 'not_a_column', 'order' => 'asc']))
            ->assertOk()
            ->json();

        $this->assertSame(
            [$newest->id, $oldest->id],
            $this->acceptanceIdsFromResponse($json),
        );
    }
}
