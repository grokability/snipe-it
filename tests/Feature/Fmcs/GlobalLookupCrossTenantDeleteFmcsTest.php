<?php

namespace Tests\Feature\Fmcs;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Department;
use App\Models\Manufacturer;
use App\Models\Statuslabel;
use App\Models\Supplier;
use App\Models\User;
use Tests\TestCase;

class GlobalLookupCrossTenantDeleteFmcsTest extends TestCase
{
    protected Company $companyA;

    protected Company $companyB;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->companyA, $this->companyB] = Company::factory()->count(2)->create();
    }

    public function test_company_a_cannot_delete_asset_model_referenced_by_company_b_asset(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $model = AssetModel::factory()->create();
        Asset::factory()->for($this->companyB)->create(['model_id' => $model->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteAssetModels()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.models.destroy', $model))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($model);
    }

    public function test_company_a_cannot_delete_statuslabel_referenced_by_company_b_asset(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $statuslabel = Statuslabel::factory()->rtd()->create();
        Asset::factory()->for($this->companyB)->create(['status_id' => $statuslabel->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteStatusLabels()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.statuslabels.destroy', $statuslabel))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($statuslabel);
    }

    public function test_company_a_cannot_delete_category_referenced_by_company_b_accessory(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $category = Category::factory()->forAccessories()->create();
        Accessory::factory()->for($this->companyB)->create(['category_id' => $category->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteCategories()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.categories.destroy', $category))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($category);
    }

    public function test_company_a_cannot_delete_manufacturer_referenced_by_company_b_accessory(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $manufacturer = Manufacturer::factory()->create();
        Accessory::factory()->for($this->companyB)->create(['manufacturer_id' => $manufacturer->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteManufacturers()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.manufacturers.destroy', $manufacturer))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($manufacturer);
    }

    public function test_company_a_cannot_delete_supplier_referenced_by_company_b_asset(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $supplier = Supplier::factory()->create();
        Asset::factory()->for($this->companyB)->create(['supplier_id' => $supplier->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteSuppliers()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.suppliers.destroy', $supplier))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($supplier);
    }

    public function test_company_a_cannot_bulk_delete_statuslabel_referenced_by_company_b_asset(): void
    {
        // GHSA-hw7g-523f-qpx9: the bulk-delete route delegates to
        // DestroyStatuslabelAction, which previously loadCount()'d
        // referencing assets under the tenant scope and read 0 for a
        // label used only by other tenants, letting the guard misfire.
        $this->settings->enableMultipleFullCompanySupport();

        $statuslabel = Statuslabel::factory()->rtd()->create();
        Asset::factory()->for($this->companyB)->create(['status_id' => $statuslabel->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteStatusLabels()->create();

        $this->actingAs($actorInA)
            ->from(route('statuslabels.index'))
            ->post(route('statuslabels.bulk.delete'), ['ids' => [$statuslabel->id]])
            ->assertRedirect(route('statuslabels.index'));

        $this->assertNotSoftDeleted($statuslabel);
    }

    public function test_company_a_cannot_bulk_delete_department_referenced_by_company_b_user(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $department = Department::factory()->create();
        $this->companyB->users()->save(User::factory()->make(['department_id' => $department->id]));

        $actorInA = User::factory()->forCompany($this->companyA)->deleteDepartments()->create();

        $this->actingAs($actorInA)
            ->from(route('departments.index'))
            ->post(route('departments.bulk.delete'), ['ids' => [$department->id]])
            ->assertRedirect(route('departments.index'));

        $this->assertNotSoftDeleted($department);
    }
}
