<?php

namespace Tests\Feature\Api\UnacceptedAcceptances;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CheckoutAcceptance;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UnacceptedAcceptancesSearchTest extends TestCase
{
    private function act(): self
    {
        return $this->actingAsForApi(User::factory()->superuser()->create());
    }

    private function itemIdsFromResponse(array $json): array
    {
        return array_map(fn (array $row) => (int) $row['id'], $json['rows']);
    }

    #[Test]
    public function search_matches_an_asset_name_substring(): void
    {
        $alphaAsset = Asset::factory()->create(['name' => 'Alpha Workstation', 'asset_tag' => 'ALPHA-01']);
        $betaAsset = Asset::factory()->create(['name' => 'Beta Server', 'asset_tag' => 'BETA-01']);

        $alpha = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($alphaAsset, 'checkoutable')->create();
        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($betaAsset, 'checkoutable')->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Alpha']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$alpha->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_an_asset_tag(): void
    {
        $asset = Asset::factory()->create(['name' => 'Gamma Laptop', 'asset_tag' => 'GAMMA-TAG-42']);
        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for(Asset::factory()->create(['name' => 'Delta', 'asset_tag' => 'DELTA-99']), 'checkoutable')
            ->create();

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($asset, 'checkoutable')->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'GAMMA-TAG']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_an_accessory_name(): void
    {
        $accessory = Accessory::factory()->create(['name' => 'Ergonomic Keyboard']);
        $otherAccessory = Accessory::factory()->create(['name' => 'Wireless Mouse']);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => Accessory::class,
            'checkoutable_id' => $accessory->id,
        ]);
        CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => Accessory::class,
            'checkoutable_id' => $otherAccessory->id,
        ]);

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Ergonomic']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_a_parent_license_name_for_license_seats(): void
    {
        $license = License::factory()->create(['name' => 'Snipe Reporter Pro']);
        $seat = LicenseSeat::factory()->for($license)->create();

        $otherLicense = License::factory()->create(['name' => 'Something Unrelated']);
        $otherSeat = LicenseSeat::factory()->for($otherLicense)->create();

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => LicenseSeat::class,
            'checkoutable_id' => $seat->id,
        ]);
        CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => LicenseSeat::class,
            'checkoutable_id' => $otherSeat->id,
        ]);

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Snipe Reporter']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_the_assignee_user_name(): void
    {
        $bob = User::factory()->create(['first_name' => 'Bob', 'last_name' => 'Smith']);
        $carol = User::factory()->create(['first_name' => 'Carol', 'last_name' => 'Jones']);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($bob, 'assignedTo')
            ->create();

        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($carol, 'assignedTo')
            ->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Smith']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_the_assignee_email(): void
    {
        $target = User::factory()->create(['email' => 'inventorylead@example.test']);
        $other = User::factory()->create(['email' => 'nomatch@example.test']);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($target, 'assignedTo')
            ->create();

        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($other, 'assignedTo')
            ->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'inventorylead']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function empty_search_term_returns_all_pending_acceptances(): void
    {
        CheckoutAcceptance::factory()->withoutActionLog()->pending()->count(3)->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => '   ']))
            ->assertOk()
            ->json();

        // Empty / whitespace-only search short-circuits so the result
        // mirrors the unfiltered response shape instead of degrading to
        // an empty page.
        $this->assertSame(3, $json['total']);
    }

    #[Test]
    public function missing_search_param_returns_all_pending_acceptances(): void
    {
        CheckoutAcceptance::factory()->withoutActionLog()->pending()->count(2)->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index'))
            ->assertOk()
            ->json();

        $this->assertSame(2, $json['total']);
    }
}
