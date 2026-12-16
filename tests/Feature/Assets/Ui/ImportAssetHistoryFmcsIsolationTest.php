<?php

namespace Tests\Feature\Assets\Ui;

use App\Models\Asset;
use App\Models\Company;
use App\Models\Import;
use App\Models\User;
use Tests\Support\Importing\AssetHistoryImportFileBuilder;
use Tests\Support\Importing\CleansUpImportFiles;
use Tests\TestCase;

/**
 * Point-in-time semantics pins for AssetHistoryImporter. Asset
 * history imports reconstruct past checkouts, so the resolver
 * intentionally ignores current CompanyableScope and SoftDeleting
 * state when matching the target user. A user who has since moved
 * tenants or been soft-deleted is still a valid historical target.
 *
 * Also exercises multi-matcher paths that pre-fix returned garbage
 * lookup keys because generateFormattedNameFromFullName's arguments
 * were swapped on every call. That bug rendered the
 * firstname.lastname / filastname / firstname matchers effectively
 * dead.
 *
 * Related: GHSA-p6hm-v55q-36jw (classified as historical-rewrite
 * design, not a tenant-isolation CVE. The argument-order swap IS
 * a bug the fix closes).
 */
class ImportAssetHistoryFmcsIsolationTest extends TestCase
{
    use CleansUpImportFiles;

    public function test_non_superuser_import_permission_holder_cannot_run_asset_history_import(): void
    {
        // Historical rewrite is a superuser-only surface. A company-
        // scoped import-permission holder must not be able to reach
        // the withoutGlobalScopes + withTrashed lookup and stamp
        // cross-tenant or soft-deleted ids onto an asset in their
        // own company.
        $actor = User::factory()->canImport()->create();
        $target = User::factory()->create(['username' => 'any.user']);
        $asset = Asset::factory()->create([
            'asset_tag' => 'AHIST-GATE-1',
            'assigned_to' => null,
            'assigned_type' => null,
        ]);

        $file = AssetHistoryImportFileBuilder::new([
            'assetTag' => $asset->asset_tag,
            'name' => $target->username,
            'email' => '',
            'checkoutDate' => now()->subDay()->format('Y-m-d H:i:s'),
            'checkinDate' => now()->addDays(30)->format('Y-m-d H:i:s'),
        ]);

        $import = Import::factory()->assetHistory()->create([
            'created_by' => $actor->id,
            'file_path' => $file->saveToImportsDirectory(),
        ]);

        $this->actingAsForApi($actor);
        $response = $this->postJson(
            route('api.imports.importFile', ['import' => $import->id]),
            [
                'import-type' => 'assetHistory',
                'import' => $import->id,
                'match_username' => true,
            ],
        );

        $response->assertStatus(500);
        $this->assertSame('import-errors', $response->json('status'));
        $asset->refresh();
        $this->assertNull($asset->assigned_to);
    }

    public function test_history_import_can_assign_to_user_who_has_since_moved_tenants(): void
    {
        // Admin reconstructing a past checkout where the target user
        // was in Company A at the time but has since moved to
        // Company B. FMCS must not block the historical record.
        $this->settings->enableMultipleFullCompanySupport();
        [$companyA, $companyB] = Company::factory()->count(2)->create();

        $actor = User::factory()->canImport()->superuser()->create();
        $asset = Asset::factory()->create([
            'asset_tag' => 'AHIST-POINT-IN-TIME-1',
            'company_id' => $companyA->id,
            'assigned_to' => null,
            'assigned_type' => null,
        ]);

        $moved = $companyB->users()->save(User::factory()->make([
            'username' => 'since.moved',
            'first_name' => 'Since',
            'last_name' => 'Moved',
        ]));

        $file = AssetHistoryImportFileBuilder::new([
            'assetTag' => $asset->asset_tag,
            'name' => $moved->username,
            'email' => '',
            'checkoutDate' => now()->subYear()->format('Y-m-d H:i:s'),
            'checkinDate' => now()->addDays(30)->format('Y-m-d H:i:s'),
        ]);

        $import = Import::factory()->assetHistory()->create([
            'created_by' => $actor->id,
            'file_path' => $file->saveToImportsDirectory(),
        ]);

        $this->actingAsForApi($actor);
        $this->postJson(
            route('api.imports.importFile', ['import' => $import->id]),
            [
                'import-type' => 'assetHistory',
                'import' => $import->id,
                'match_username' => true,
            ],
        )->assertOk();

        $asset->refresh();
        $this->assertSame($moved->id, (int) $asset->assigned_to);
        $this->assertDatabaseHas('action_logs', [
            'item_id' => $asset->id,
            'target_id' => $moved->id,
            'target_type' => User::class,
            'action_type' => 'checkout',
        ]);
    }

    public function test_history_import_can_assign_to_soft_deleted_user(): void
    {
        // Same reasoning as the FMCS case. A user who has since been
        // soft-deleted was still the real holder at the time, and the
        // historical record must reflect that.
        $actor = User::factory()->canImport()->superuser()->create();
        $asset = Asset::factory()->create([
            'asset_tag' => 'AHIST-POINT-IN-TIME-2',
            'assigned_to' => null,
            'assigned_type' => null,
        ]);

        $trashed = User::factory()->trashed()->create([
            'username' => 'trashed.target',
            'first_name' => 'Trashed',
            'last_name' => 'Target',
        ]);

        $file = AssetHistoryImportFileBuilder::new([
            'assetTag' => $asset->asset_tag,
            'name' => $trashed->username,
            'email' => '',
            'checkoutDate' => now()->subYear()->format('Y-m-d H:i:s'),
            'checkinDate' => now()->addDays(30)->format('Y-m-d H:i:s'),
        ]);

        $import = Import::factory()->assetHistory()->create([
            'created_by' => $actor->id,
            'file_path' => $file->saveToImportsDirectory(),
        ]);

        $this->actingAsForApi($actor);
        $this->postJson(
            route('api.imports.importFile', ['import' => $import->id]),
            [
                'import-type' => 'assetHistory',
                'import' => $import->id,
                'match_username' => true,
            ],
        )->assertOk();

        $asset->refresh();
        $this->assertSame($trashed->id, (int) $asset->assigned_to);
    }

    public function test_history_import_matches_firstname_lastname_matcher_after_argument_order_fix(): void
    {
        // Pre-fix, generateFormattedNameFromFullName was called with
        // ($format, $name) instead of ($name, $format), so the
        // firstname.lastname matcher below computed a garbage lookup
        // key that never matched anyone. The fix swapped the
        // arguments on all four callsites. This test pins that the
        // firstname.lastname matcher actually finds the expected
        // user now.
        $actor = User::factory()->canImport()->superuser()->create();
        $target = User::factory()->create([
            'first_name' => 'Avery',
            'last_name' => 'Nguyen',
            'username' => 'avery.nguyen',
        ]);

        $asset = Asset::factory()->create([
            'asset_tag' => 'AHIST-FIRSTDOTLAST-1',
            'assigned_to' => null,
            'assigned_type' => null,
        ]);

        $file = AssetHistoryImportFileBuilder::new([
            'assetTag' => $asset->asset_tag,
            // Supply the full name so the firstname.lastname
            // matcher has to derive the username format.
            'name' => 'Avery Nguyen',
            'email' => '',
            'checkoutDate' => now()->subMonth()->format('Y-m-d H:i:s'),
            'checkinDate' => now()->addDays(30)->format('Y-m-d H:i:s'),
        ]);

        $import = Import::factory()->assetHistory()->create([
            'created_by' => $actor->id,
            'file_path' => $file->saveToImportsDirectory(),
        ]);

        $this->actingAsForApi($actor);
        $this->postJson(
            route('api.imports.importFile', ['import' => $import->id]),
            [
                'import-type' => 'assetHistory',
                'import' => $import->id,
                'match_firstnamelastname' => true,
            ],
        )->assertOk();

        $asset->refresh();
        $this->assertSame($target->id, (int) $asset->assigned_to);
    }
}
