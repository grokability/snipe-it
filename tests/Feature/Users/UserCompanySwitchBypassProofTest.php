<?php

namespace Tests\Feature\Users;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\Company;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Regression coverage for GHSA-vm72-j3v4-469p.
 */
class UserCompanySwitchBypassProofTest extends TestCase
{
    public function test_api_patch_company_ids_rejects_company_switch_when_items_still_assigned(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();
        $asset = Asset::factory()->assignedToUser($target)->create(['company_id' => $companyA->id]);

        $response = $this->actingAsForApi($editor)
            ->patchJson(route('api.users.update', $target->id), [
                'company_ids' => [$companyB->id],
            ])
            ->assertOk();

        $this->assertSame('error', $response->json('status'));
        $this->assertSame([$companyA->id], $this->pivotCompanyIds($target));
        $this->assertSame($companyA->id, (int) $asset->fresh()->company_id);
        $this->assertSame($target->id, (int) $asset->fresh()->assigned_to);
    }

    public function test_web_single_user_update_company_ids_rejects_company_switch_when_items_still_assigned(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();
        $asset = Asset::factory()->assignedToUser($target)->create(['company_id' => $companyA->id]);

        $this->actingAs($editor)
            ->from(route('users.edit', $target->id))
            ->put(route('users.update', $target->id), [
                'first_name' => $target->first_name,
                'last_name' => $target->last_name,
                'username' => $target->username,
                'email' => $target->email,
                'activated' => 1,
                'company_ids' => [$companyB->id],
            ])
            ->assertRedirect(route('users.edit', $target->id))
            ->assertSessionHasErrors('company_ids');

        $this->assertSame([$companyA->id], $this->pivotCompanyIds($target));
        $this->assertSame($target->id, (int) $asset->fresh()->assigned_to);
    }

    public function test_web_bulk_user_update_skips_company_switch_when_items_still_assigned(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();
        $asset = Asset::factory()->assignedToUser($target)->create(['company_id' => $companyA->id]);

        $this->actingAs($editor)
            ->from(route('users.index'))
            ->post(route('users/bulkeditsave'), [
                'ids' => [$target->id],
                'company_ids' => [$companyB->id],
            ])
            ->assertRedirect(route('users.index'));

        $this->assertSame([$companyA->id], $this->pivotCompanyIds($target));
        $this->assertSame($target->id, (int) $asset->fresh()->assigned_to);
    }

    public function test_rule_catches_license_seat_orphans_on_legacy_company_id_payload(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();

        $license = License::factory()->create([
            'seats' => 1,
            'company_id' => $companyA->id,
            'expiration_date' => null,
            'termination_date' => null,
        ]);
        $seat = $license->licenseseats()->withoutGlobalScopes()->firstOrFail();
        $seat->assigned_to = $target->id;
        $seat->save();

        $response = $this->actingAsForApi($editor)
            ->patchJson(route('api.users.update', $target->id), [
                'company_id' => $companyB->id,
            ])
            ->assertOk();

        $this->assertSame('error', $response->json('status'));
        $this->assertSame([$companyA->id], $this->pivotCompanyIds($target));
        $this->assertSame($companyA->id, (int) License::withoutGlobalScopes()->findOrFail($license->id)->company_id);
        $this->assertSame($target->id, (int) LicenseSeat::withoutGlobalScopes()->findOrFail($seat->id)->assigned_to);
    }

    public function test_rule_catches_accessory_orphans_on_company_ids_payload(): void
    {
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();

        $accessory = Accessory::factory()->create(['company_id' => $companyA->id, 'qty' => 5]);
        // The accessories_checkout pivot is Snipe-IT custom shape, so
        // we insert directly rather than letting the BelongsToMany
        // pivot inference drive the column list.
        DB::table('accessories_checkout')->insert([
            'accessory_id' => $accessory->id,
            'assigned_to' => $target->id,
            'assigned_type' => User::class,
            'created_by' => $editor->id,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $response = $this->actingAsForApi($editor)
            ->patchJson(route('api.users.update', $target->id), [
                'company_ids' => [$companyB->id],
            ])
            ->assertOk();

        $this->assertSame('error', $response->json('status'));
        $this->assertSame([$companyA->id], $this->pivotCompanyIds($target));
    }

    public function test_company_ids_switch_is_allowed_when_user_holds_no_items(): void
    {
        // Positive counter-case. A user with no assigned items can be
        // moved between companies freely.
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();

        $this->actingAsForApi($editor)
            ->patchJson(route('api.users.update', $target->id), [
                'company_ids' => [$companyB->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $this->assertSame([$companyB->id], $this->pivotCompanyIds($target));
    }

    public function test_company_ids_switch_is_allowed_when_target_set_includes_the_items_company(): void
    {
        // Positive counter-case. Adding Company B while keeping Company A
        // is not a stranding event: the user stays in Company A, so
        // Company A's items remain valid.
        $this->settings->enableMultipleFullCompanySupport();
        $this->settings->disableFloaterMode();

        [$companyA, $companyB] = Company::factory()->count(2)->create();
        $editor = $this->createMultiCompanyEditor($companyA, $companyB);
        $target = User::factory()->forCompany($companyA)->create();
        Asset::factory()->assignedToUser($target)->create(['company_id' => $companyA->id]);

        $this->actingAsForApi($editor)
            ->patchJson(route('api.users.update', $target->id), [
                'company_ids' => [$companyA->id, $companyB->id],
            ])
            ->assertOk()
            ->assertJsonPath('status', 'success');

        $pivot = $this->pivotCompanyIds($target);
        sort($pivot);
        $this->assertSame([$companyA->id, $companyB->id], $pivot);
    }

    private function createMultiCompanyEditor(Company $companyA, Company $companyB): User
    {
        $editor = User::factory()->editUsers()->viewUsers()->create();
        $editor->companies()->sync([$companyA->id, $companyB->id]);

        return $editor;
    }

    /**
     * @return list<int>
     */
    private function pivotCompanyIds(User $user): array
    {
        return DB::table('company_user')
            ->where('user_id', $user->id)
            ->orderBy('company_id')
            ->pluck('company_id')
            ->map(fn($id) => (int) $id)
            ->all();
    }
}
