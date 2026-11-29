<?php

namespace Tests\Feature\Fmcs;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Company;
use App\Models\Department;
use App\Models\Location;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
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

    public function test_company_a_cannot_delete_location_referenced_by_company_b_asset_when_location_scoping_is_off(): void
    {
        $this->settings->set([
            'full_multiple_companies_support' => 1,
            'scope_locations_fmcs' => 0,
            'null_company_is_floater' => 1,
        ]);

        $location = Location::factory()->create(['company_id' => null]);
        Asset::factory()->for($this->companyB)->create(['rtd_location_id' => $location->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteLocations()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.locations.destroy', $location))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($location);
    }

    public function test_company_a_cannot_delete_maintenance_type_referenced_by_company_b_maintenance(): void
    {
        $this->settings->enableMultipleFullCompanySupport();

        $type = MaintenanceType::factory()->create();
        $assetInB = Asset::factory()->for($this->companyB)->create();
        Maintenance::factory()->create([
            'maintenance_type_id' => $type->id,
            'item_id' => $assetInB->id,
            'item_type' => Asset::class,
        ]);

        $actorInA = User::factory()->forCompany($this->companyA)->create([
            'permissions' => json_encode(['maintenances.delete' => '1']),
        ]);

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.maintenance-types.destroy', $type))
            ->assertStatus(409)
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($type);
    }

    public function test_company_a_cannot_delete_floater_department_referenced_by_company_b_user(): void
    {
        $this->settings->enableFloaterMode();

        $department = Department::factory()->create(['company_id' => null]);
        User::factory()->forCompany($this->companyB)->create(['department_id' => $department->id]);

        $actorInA = User::factory()->forCompany($this->companyA)->deleteDepartments()->create();

        $this->actingAsForApi($actorInA)
            ->deleteJson(route('api.departments.destroy', $department))
            ->assertOk()
            ->assertStatusMessageIs('error');

        $this->assertNotSoftDeleted($department);
    }
}
