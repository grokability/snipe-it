<?php

namespace Tests\Feature\Api\UnacceptedAcceptances;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\CheckoutAcceptance;
use App\Models\Company;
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
        // Set the categories on both accessories so the default
        // CategoryFactory faker->catchPhrase() cannot auto-generate a
        // name that happens to contain the search term and inflate
        // the match count.
        $matchingCategory = Category::factory()->create(['name' => 'Accessory Category Alpha', 'category_type' => 'accessory']);
        $otherCategory = Category::factory()->create(['name' => 'Accessory Category Beta', 'category_type' => 'accessory']);
        $accessory = Accessory::factory()->for($matchingCategory)->create(['name' => 'Ergonomic Keyboard']);
        $otherAccessory = Accessory::factory()->for($otherCategory)->create(['name' => 'Wireless Mouse']);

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

        // Pin the underlying asset chain on both acceptances so that
        // an auto-created AssetModel / Category / Manufacturer /
        // Company / Supplier with a faker name like catchPhrase or
        // company can't incidentally contain "Smith" and inflate 
        // match count.
        $matchingAsset = Asset::factory()->create([
            'name' => 'Device Alpha',
            'asset_tag' => 'ASGN-ALPHA',
        ]);
        $otherAsset = Asset::factory()->create([
            'name' => 'Device Beta',
            'asset_tag' => 'ASGN-BETA',
        ]);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($bob, 'assignedTo')
            ->for($matchingAsset, 'checkoutable')
            ->create();

        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($carol, 'assignedTo')
            ->for($otherAsset, 'checkoutable')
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
    public function search_matches_an_asset_category_name(): void
    {
        $category = Category::factory()->assetLaptopCategory()->create(['name' => 'Laptop']);
        $model = AssetModel::factory()->for($category)->create(['name' => 'Model X']);
        $asset = Asset::factory()->for($model, 'model')->create(['name' => 'Device 1', 'asset_tag' => 'DEV-1']);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($asset, 'checkoutable')->create();

        $otherCategory = Category::factory()->assetLaptopCategory()->create(['name' => 'Monitors']);
        $otherModel = AssetModel::factory()->for($otherCategory)->create(['name' => 'Model Y']);
        $otherAsset = Asset::factory()->for($otherModel, 'model')->create(['name' => 'Device 2', 'asset_tag' => 'DEV-2']);
        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($otherAsset, 'checkoutable')->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'lap']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_an_asset_model_name(): void
    {
        // Set the categories on both models so the default
        // CategoryFactory faker->catchPhrase() on the auto-created
        // relation cannot contain the search term and inflate the
        // match count.
        $matchingCategory = Category::factory()->create(['name' => 'Asset Category Alpha', 'category_type' => 'asset']);
        $otherCategory = Category::factory()->create(['name' => 'Asset Category Beta', 'category_type' => 'asset']);
        $model = AssetModel::factory()->for($matchingCategory)->create(['name' => 'Latitude 9420']);
        $asset = Asset::factory()->for($model, 'model')->create(['name' => 'Device 1']);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($asset, 'checkoutable')->create();

        $otherModel = AssetModel::factory()->for($otherCategory)->create(['name' => 'Something Else']);
        $otherAsset = Asset::factory()->for($otherModel, 'model')->create(['name' => 'Device 2']);
        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($otherAsset, 'checkoutable')->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Latitude']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_an_asset_company_name(): void
    {
        // Pin the full chain (company, model, category) on both assets
        // so no auto-created relation with a faker name can contain the
        // search term and inflate the match count.
        $matchingCategory = Category::factory()->create(['name' => 'Asset Category Alpha', 'category_type' => 'asset']);
        $otherCategory = Category::factory()->create(['name' => 'Asset Category Beta', 'category_type' => 'asset']);
        $matchingModel = AssetModel::factory()->for($matchingCategory)->create(['name' => 'Device Model Alpha']);
        $otherModel = AssetModel::factory()->for($otherCategory)->create(['name' => 'Device Model Beta']);
        $otherCompany = Company::factory()->create(['name' => 'Unrelated Company']);

        $company = Company::factory()->create(['name' => 'Acme Robotics']);
        $asset = Asset::factory()->for($company)->for($matchingModel, 'model')->create(['name' => 'Device 1']);

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($asset, 'checkoutable')->create();

        $otherAsset = Asset::factory()->for($otherCompany)->for($otherModel, 'model')->create(['name' => 'Device 2']);
        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($otherAsset, 'checkoutable')->create();

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Acme']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
    }

    #[Test]
    public function search_matches_a_license_seat_parent_license_category(): void
    {
        $category = Category::factory()->create(['name' => 'Productivity Suites', 'category_type' => 'license']);
        $license = License::factory()->for($category)->create(['name' => 'License Alpha']);
        $seat = LicenseSeat::factory()->for($license)->create();

        $matching = CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => LicenseSeat::class,
            'checkoutable_id' => $seat->id,
        ]);

        // Pin License Beta's category explicitly so the default
        // CategoryFactory's faker->catchPhrase() name can't end up w/a
        // phrase that happens to contain 'Productivity' and mess up
        // match count.
        $otherCategory = Category::factory()->create(['name' => 'Unrelated Category', 'category_type' => 'license']);
        $otherSeat = LicenseSeat::factory()->for(
            License::factory()->for($otherCategory)->create(['name' => 'License Beta'])
        )->create();
        CheckoutAcceptance::factory()->withoutActionLog()->pending()->create([
            'checkoutable_type' => LicenseSeat::class,
            'checkoutable_id' => $otherSeat->id,
        ]);

        $json = $this->act()
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Productivity']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$matching->id], $this->itemIdsFromResponse($json));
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

    /**
     * FMCS adversarial: a non-superuser viewer in Company A searching
     * by an asset name must not surface a Company-B asset with the same
     * (or substring-matching) name. Pins the tenant-isolation contract
     * for the search so a future refactor that bypasses
     * visibleToCurrentUser() or weakens CompanyableScope on the join
     * can not silently reintroduce a cross-tenant oracle.
     */
    #[Test]
    public function search_does_not_leak_cross_tenant_assets_under_fmcs(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $assetA = Asset::factory()->for($companyA)->create(['name' => 'Shared Name Workstation', 'asset_tag' => 'A-01']);
        $assetB = Asset::factory()->for($companyB)->create(['name' => 'Shared Name Workstation', 'asset_tag' => 'B-01']);

        $acceptanceA = CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($assetA, 'checkoutable')->create();

        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($assetB, 'checkoutable')->create();

        $viewerInCompanyA = $companyA->users()->save(User::factory()->viewAssets()->checkoutAssets()->make());

        $json = $this->actingAsForApi($viewerInCompanyA)
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => 'Shared Name']))
            ->assertOk()
            ->json();

        $this->assertSame(1, $json['total']);
        $this->assertSame([$acceptanceA->id], $this->itemIdsFromResponse($json));
    }

    /**
     * FMCS adversarial: a non-superuser viewer in Company A searching
     * by a user email / name must not surface a Company-B user who has
     * a pending acceptance on a Company-B item. Covers both the
     * assignee-side CompanyableScope (users pivot) AND the outer
     * visibleToCurrentUser() filter on the checkoutable: either guard
     * silently failing should fail this test.
     */
    #[Test]
    public function search_does_not_leak_cross_tenant_assignees_under_fmcs(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $sharedEmail = 'shared-' . uniqid() . '@example.test';

        $userInA = $companyA->users()->save(User::factory()->make(['email' => 'companya-' . uniqid() . '@example.test']));
        $userInB = $companyB->users()->save(User::factory()->make(['email' => $sharedEmail]));

        $assetA = Asset::factory()->for($companyA)->create();
        $assetB = Asset::factory()->for($companyB)->create();

        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($assetA, 'checkoutable')
            ->for($userInA, 'assignedTo')
            ->create();

        CheckoutAcceptance::factory()->withoutActionLog()->pending()
            ->for($assetB, 'checkoutable')
            ->for($userInB, 'assignedTo')
            ->create();

        $viewerInCompanyA = $companyA->users()->save(User::factory()->viewAssets()->checkoutAssets()->make());

        $json = $this->actingAsForApi($viewerInCompanyA)
            ->getJson(route('api.unaccepted-acceptances.index', ['search' => $sharedEmail]))
            ->assertOk()
            ->json();

        // Company-B user's email matches the search term, but their
        // acceptance is on a Company-B asset. Must not appear.
        $this->assertSame(0, $json['total']);
        $this->assertSame([], $json['rows']);
    }
}
