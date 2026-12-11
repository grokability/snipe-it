<?php

namespace Tests\Feature\Categories\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

class IndexCategoriesTest extends TestCase
{
    public function test_viewing_category_index_requires_permission()
    {
        $this->actingAsForApi(User::factory()->create())
            ->getJson(route('api.categories.index'))
            ->assertForbidden();
    }

    public function test_category_index_returns_expected_search_results()
    {
        Category::factory()->count(10)->create();
        Category::factory()->count(1)->forAssets()->create(['name' => 'My Test Category']);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(
                route('api.categories.index', [
                    'search' => 'My Test Category',
                    'sort' => 'name',
                    'order' => 'asc',
                    'offset' => '0',
                    'limit' => '20',
                ]))
            ->assertOk()
            ->assertJsonStructure([
                'total',
                'rows',
            ])
            ->assertJson([
                'total' => 1,
            ]);

    }

    public function test_category_index_returns_expected_categories()
    {
        $this->markTestIncomplete('Not sure why the category factory is generating one more than expected here.');
        Category::factory()->count(3)->create();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(
                route('api.categories.index', [
                    'sort' => 'id',
                    'order' => 'asc',
                    'offset' => '0',
                    'limit' => '20',
                ]))
            ->assertOk()
            ->assertJsonStructure([
                'total',
                'rows',
            ])
            ->assertJson([
                'total' => 3,
            ]);

    }

    public function test_category_index_counts_ready_to_deploy_and_unassigned_assets(): void
    {
        $category = Category::factory()->forAssets()->create(['name' => 'Deployable inventory laptops']);
        $emptyCategory = Category::factory()->forAssets()->create(['name' => 'Deployable inventory docks']);
        $accessoryCategory = Category::factory()->forAccessories()->create(['name' => 'Deployable inventory keyboards']);
        $model = AssetModel::factory()->for($category)->create();
        $secondModel = AssetModel::factory()->for($category)->create();
        $readyStatus = Statuslabel::factory()->readyToDeploy()->create();
        $readyAssets = Asset::factory()->for($readyStatus, 'status');

        $readyAssets->for($model, 'model')->create();
        $readyAssets->for($secondModel, 'model')->create();
        $readyAssets->for($model, 'model')->assignedToUser()->create();
        $readyAssets->for($model, 'model')->create()->delete();
        Asset::factory()->for($model, 'model')->for(Statuslabel::factory()->pending(), 'status')->create();
        Asset::factory()->for($model, 'model')->for(Statuslabel::factory()->archived(), 'status')->create();
        Asset::factory()->for($model, 'model')->for(Statuslabel::factory()->outForRepair(), 'status')->create();
        $readyAssets->create();

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(route('api.categories.index', [
                'search' => 'Deployable inventory',
                'sort' => 'id',
                'order' => 'asc',
            ]))
            ->assertOk()
            ->assertJsonPath('rows.0.id', $category->id)
            ->assertJsonPath('rows.0.ready_to_deploy_count', 2)
            ->assertJsonPath('rows.0.unassigned_count', 5)
            ->assertJsonPath('rows.1.id', $emptyCategory->id)
            ->assertJsonMissingPath('rows.1.ready_to_deploy_count')
            ->assertJsonMissingPath('rows.1.unassigned_count')
            ->assertJsonPath('rows.2.id', $accessoryCategory->id)
            ->assertJsonMissingPath('rows.2.ready_to_deploy_count')
            ->assertJsonMissingPath('rows.2.unassigned_count');
    }

    public function test_status_counts_respect_company_scoping(): void
    {
        [$company, $otherCompany] = Company::factory()->count(2)->create();
        $category = Category::factory()->forAssets()->create();
        $model = AssetModel::factory()->for($category)->create();
        $readyAssets = Asset::factory()->for($model, 'model')->for(Statuslabel::factory()->readyToDeploy(), 'status');
        $readyAssets->for($company)->create();
        $readyAssets->for($otherCompany)->create();
        $viewer = $company->users()->save(User::factory()->viewCategories()->viewAssets()->make());
        $this->settings->enableMultipleFullCompanySupport();

        $this->actingAsForApi($viewer)
            ->getJson(route('api.categories.index', ['name' => $category->name]))
            ->assertOk()
            ->assertJsonPath('rows.0.id', $category->id)
            ->assertJsonPath('rows.0.ready_to_deploy_count', 1)
            ->assertJsonPath('rows.0.unassigned_count', 1);
    }

    public function test_category_index_can_sort_by_has_eula_ascending()
    {
        $searchPrefix = 'has-eula-asc-'.uniqid();

        $withoutEula = Category::factory()->forAssets()->create([
            'name' => $searchPrefix.'-without',
            'eula_text' => '',
        ]);

        $withEula = Category::factory()->forAssets()->create([
            'name' => $searchPrefix.'-with',
            'eula_text' => 'This category has a EULA.',
        ]);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(
                route('api.categories.index', [
                    'search' => $searchPrefix,
                    'sort' => 'has_eula',
                    'order' => 'asc',
                    'offset' => '0',
                    'limit' => '20',
                ]))
            ->assertOk()
            ->assertJson([
                'total' => 2,
            ])
            ->assertJsonPath('rows.0.id', $withoutEula->id)
            ->assertJsonPath('rows.1.id', $withEula->id);
    }

    public function test_category_index_can_sort_by_has_eula_descending()
    {
        $searchPrefix = 'has-eula-desc-'.uniqid();

        $withoutEula = Category::factory()->forAssets()->create([
            'name' => $searchPrefix.'-without',
            'eula_text' => '',
        ]);

        $withEula = Category::factory()->forAssets()->create([
            'name' => $searchPrefix.'-with',
            'eula_text' => 'This category has a EULA.',
        ]);

        $this->actingAsForApi(User::factory()->superuser()->create())
            ->getJson(
                route('api.categories.index', [
                    'search' => $searchPrefix,
                    'sort' => 'has_eula',
                    'order' => 'desc',
                    'offset' => '0',
                    'limit' => '20',
                ]))
            ->assertOk()
            ->assertJson([
                'total' => 2,
            ])
            ->assertJsonPath('rows.0.id', $withEula->id)
            ->assertJsonPath('rows.1.id', $withoutEula->id);
    }
}
