<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\UpdateAccessoryTool;
use App\Mcp\Tools\UpdateComponentTool;
use App\Mcp\Tools\UpdateDepartmentTool;
use App\Mcp\Tools\UpdateLicenseTool;
use App\Models\Accessory;
use App\Models\Company;
use App\Models\Component;
use App\Models\Department;
use App\Models\License;
use App\Models\User;
use Laravel\Mcp\Request;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-pm92-3g32-c42h and every other MCP
 * update path that writes `company_id`. The pre-fix pattern guarded
 * the Company::getIdForCurrentUser call with `! empty($input['company_id'])`,
 * which skipped the branch for submitted null and let the preceding
 * fill()'s null persist, detaching the record from the caller's
 * company under FMCS + floater mode.
 *
 * The fix is `array_key_exists`, which accepts any explicitly-
 * submitted value including null and routes it through
 * Company::getIdForCurrentUser so the null gets remapped back to
 * the caller's own company.
 *
 * Every MCP update tool that writes `company_id` must have one row
 * here. If another one shows up, add it rather than debating whether
 * this one is "different".
 */
class McpUpdateCompanyIdDetachTest extends TestCase
{
    private Company $companyA;

    private User $editorInA;

    protected function setUp(): void
    {
        parent::setUp();

        $this->companyA = Company::factory()->create();
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->enableFloaterMode();

        $this->editorInA = $this->companyA->users()->save(
            User::factory()
                ->editLicenses()
                ->editAccessories()
                ->editComponents()
                ->admin()
                ->make()
        );
    }

    public function test_update_license_null_company_id_keeps_record_in_actor_company(): void
    {
        $license = License::factory()->for($this->companyA)->create();

        $this->actingAs($this->editorInA);

        $response = (new UpdateLicenseTool)->handle(new Request([
            'id' => $license->id,
            'company_id' => null,
        ]));

        $this->assertFalse($response->responses()->first()->isError(), 'Update should succeed, just not detach.');
        $this->assertSame($this->companyA->id, $license->fresh()->company_id);
    }

    public function test_update_accessory_null_company_id_keeps_record_in_actor_company(): void
    {
        $accessory = Accessory::factory()->for($this->companyA)->create();

        $this->actingAs($this->editorInA);

        $response = (new UpdateAccessoryTool)->handle(new Request([
            'id' => $accessory->id,
            'company_id' => null,
        ]));

        $this->assertFalse($response->responses()->first()->isError());
        $this->assertSame($this->companyA->id, $accessory->fresh()->company_id);
    }

    public function test_update_component_null_company_id_keeps_record_in_actor_company(): void
    {
        $component = Component::factory()->for($this->companyA)->create();

        $this->actingAs($this->editorInA);

        $response = (new UpdateComponentTool)->handle(new Request([
            'id' => $component->id,
            'company_id' => null,
        ]));

        $this->assertFalse($response->responses()->first()->isError());
        $this->assertSame($this->companyA->id, $component->fresh()->company_id);
    }

    public function test_update_department_null_company_id_keeps_record_in_actor_company(): void
    {
        $department = Department::factory()->for($this->companyA)->create();

        $this->actingAs($this->editorInA);

        $response = (new UpdateDepartmentTool)->handle(new Request([
            'id' => $department->id,
            'company_id' => null,
        ]));

        $this->assertFalse($response->responses()->first()->isError());
        $this->assertSame($this->companyA->id, $department->fresh()->company_id);
    }
}
