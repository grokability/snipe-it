<?php

use App\Models\Asset;
use App\Models\Company;
use App\Models\CustomField;
use App\Models\Statuslabel;
use App\Models\User;

/**
 * Coverage for PATCH /api/v1/hardware/bulk. `ids` in the request body names
 * which assets to touch; every other body field is the shared update payload
 * applied to each. Response is always the per-row envelope:
 * `{status, messages, results: [ {id, status, messages, payload} ]}`.
 *
 * Backward-compat coverage for the singular endpoint (PATCH /hardware/{asset},
 * legacy `{status, messages, payload}` shape) lives in UpdateAssetTest.
 */
function bulkUrl(): string
{
    return route('api.assets.bulk-update');
}

test('requires permission', function () {
    $a = Asset::factory()->create();
    $b = Asset::factory()->create();

    $this->actingAsForApi(User::factory()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, $b->id],
            'name' => 'nope',
        ])
        ->assertForbidden();
});

test('updates all assets and returns per row envelope', function () {
    [$a, $b, $c] = Asset::factory()->count(3)->create();
    $status = Statuslabel::factory()->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, $b->id, $c->id],
            'status_id' => $status->id,
            'notes' => 'bulk updated',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    $results = $response->json('results');
    expect($results)->toHaveCount(3);

    foreach ([$a, $b, $c] as $original) {
        $fresh = $original->fresh();
        expect($fresh->status_id)->toEqual($status->id, "status_id not applied to asset {$original->id}");
        expect($fresh->notes)->toEqual('bulk updated', "notes not applied to asset {$original->id}");
    }

    expect($results[0])->toHaveKey('id');
    expect($results[0])->toHaveKey('status');
    expect($results[0])->toHaveKey('messages');
    expect($results[0])->toHaveKey('payload');
    expect($results[0]['status'])->toBe('success');
    expect($results[0]['payload'])->not->toBeNull();
});

test('input order is preserved in results', function () {
    [$a, $b, $c] = Asset::factory()->count(3)->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$c->id, $a->id, $b->id],
            'notes' => 'order check',
        ])
        ->assertOk();

    $ids = array_column($response->json('results'), 'id');
    expect($ids)->toBe([$c->id, $a->id, $b->id]);
});

test('nonexistent id is reported as row error', function () {
    $a = Asset::factory()->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, 999999],
            'notes' => 'partial',
        ])
        ->assertOk();

    expect($response->json('status'))->toBe('partial');

    $rows = collect($response->json('results'))->keyBy('id');
    expect($rows[$a->id]['status'])->toBe('success');
    expect($rows[999999]['status'])->toBe('error');
    expect($rows[999999]['payload'])->toBeNull();
});

test('all failures produce overall error status', function () {
    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [999998, 999999],
            'notes' => 'nothing exists',
        ])
        ->assertOk();

    expect($response->json('status'))->toBe('error');
    expect($response->json('results'))->toHaveCount(2);

    foreach ($response->json('results') as $row) {
        expect($row['status'])->toBe('error');
    }
});

test('duplicate ids are only processed once', function () {
    $a = Asset::factory()->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, $a->id, $a->id],
            'notes' => 'once please',
        ])
        ->assertOk();

    expect($response->json('results'))->toHaveCount(1);
    expect($response->json('results.0.id'))->toBe($a->id);
});

test('invalid field fans the validation error out to every row', function () {
    // A status_id that references a non-existent status_label fails
    // request-level validation before any row is attempted, so the
    // response can't distinguish which ids succeeded vs failed. The
    // failedValidation() hook on BulkUpdateAssetsRequest emits the
    // per-row envelope though, with the same error copied onto each id.
    [$a, $b] = Asset::factory()->count(2)->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, $b->id],
            'status_id' => 999999,
        ])
        ->assertJsonPath('status', 'error')
        ->assertJsonCount(2, 'results');

    $rows = collect($response->json('results'))->keyBy('id');
    foreach ([$a->id, $b->id] as $id) {
        expect($rows[$id]['status'])->toBe('error');
        expect($rows[$id]['messages'])->toHaveKey('status_id');
    }
});

test('missing ids field is a request level validation error', function () {
    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'notes' => 'no ids provided',
        ])
        ->assertJsonPath('status', 'error');

    // With no `ids`, there are no rows to fan errors onto — messages
    // carries the raw validator error bag.
    expect($response->json('messages'))->toHaveKey('ids');
    expect($response->json('results'))->toBe([]);
});

test('custom field can be updated across assets sharing a model', function () {
    // Regression: pre-fix, MayContainCustomFields on the bulk path set
    // $asset_model = null and flagged EVERY _snipeit_* field as not-on-model,
    // failing request-level validation. Fix: on bulk, skip the per-model
    // membership check and defer to per-row save behavior.
    $this->markIncompleteIfMySQL('Custom Field Tests do not work in MySQL');

    $customField = CustomField::factory()->create();
    [$a, $b] = Asset::factory()->hasMultipleCustomFields([$customField])->count(2)->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, $b->id],
            $customField->db_column_name() => 'bulk custom',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    foreach ([$a, $b] as $asset) {
        expect($asset->fresh()->{$customField->db_column_name()})->toBe('bulk custom');
    }

    $rows = collect($response->json('results'))->keyBy('id');
    expect($rows[$a->id]['status'])->toBe('success');
    expect($rows[$b->id]['status'])->toBe('success');
});

test('custom field absent from some models is silently ignored on those rows', function () {
    // Half the batch carries the field, half doesn't. Rows whose model
    // doesn't carry the field still succeed (their row is a no-op for
    // that field); rows whose model does carry it get the write.
    // Matches the per-row apply loop's "iterate the asset's own fieldset"
    // behavior — a field the model doesn't know is never touched.
    $this->markIncompleteIfMySQL('Custom Field Tests do not work in MySQL');

    $customField = CustomField::factory()->create();
    $withField = Asset::factory()->hasMultipleCustomFields([$customField])->create();
    $withoutField = Asset::factory()->create();

    $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$withField->id, $withoutField->id],
            $customField->db_column_name() => 'partial write',
            'notes' => 'both should update notes',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    expect($withField->fresh()->{$customField->db_column_name()})->toBe('partial write');

    // Notes still applied on the row that didn't carry the custom field.
    expect($withoutField->fresh()->notes)->toBe('both should update notes');
});

test('unknown custom field column is still a request level validation error', function () {
    // We drop the per-model membership check on bulk, but we still catch
    // truly nonexistent custom-field columns (typo protection). Every
    // targeted row gets the same error via the failedValidation reshape.
    $this->markIncompleteIfMySQL('Custom Field Tests do not work in MySQL');

    [$a, $b] = Asset::factory()->count(2)->create();

    $response = $this->actingAsForApi(User::factory()->editAssets()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$a->id, $b->id],
            '_snipeit_totally_bogus_9999' => 'nope',
        ])
        ->assertJsonPath('status', 'error');

    $rows = collect($response->json('results'))->keyBy('id');
    foreach ([$a->id, $b->id] as $id) {
        expect($rows[$id]['status'])->toBe('error');
        expect($rows[$id]['messages'])->toHaveKey('_snipeit_totally_bogus_9999');
    }
});

test('superuser bypasses fmcs and updates assets in any company', function () {
    // FMCS on, but a superuser is exempt from CompanyableScope — they can
    // see and update assets in every company. A bulk request touching
    // assets in two different companies should succeed on both rows.
    $this->settings->enableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $assetA = Asset::factory()->create(['company_id' => $companyA->id]);
    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);

    $response = $this->actingAsForApi(User::factory()->superuser()->create())
        ->patchJson(bulkUrl(), [
            'ids' => [$assetA->id, $assetB->id],
            'notes' => 'superuser bulk touch',
        ])
        ->assertOk()
        ->assertJsonPath('status', 'success');

    $rows = collect($response->json('results'))->keyBy('id');
    expect($rows[$assetA->id]['status'])->toBe('success');
    expect($rows[$assetB->id]['status'])->toBe('success');

    expect($assetA->fresh()->notes)->toBe('superuser bulk touch');
    expect($assetB->fresh()->notes)->toBe('superuser bulk touch');
});

test('respects fmcs scoping for non superuser', function () {
    // Caller scoped to company A asking to update assets [A-owned, B-owned]
    // should see the B-owned row surface as `does_not_exist` — the query-level
    // CompanyableScope hides it from `Asset::whereIn(...)`, so the row falls
    // into the "no such asset" branch. The A-owned row goes through as normal.
    $this->settings->enableMultipleFullCompanySupport();

    $companyA = Company::factory()->create();
    $companyB = Company::factory()->create();

    $userA = User::factory()->editAssets()->forCompany($companyA->id)->create();
    $assetA = Asset::factory()->create(['company_id' => $companyA->id, 'created_by' => $userA->id]);
    $assetB = Asset::factory()->create(['company_id' => $companyB->id]);

    $response = $this->actingAsForApi($userA)
        ->patchJson(bulkUrl(), [
            'ids' => [$assetA->id, $assetB->id],
            'notes' => 'fmcs check',
        ])
        ->assertOk();

    expect($response->json('status'))->toBe('partial');

    $rows = collect($response->json('results'))->keyBy('id');
    expect($rows[$assetA->id]['status'])->toBe('success');
    expect($rows[$assetB->id]['status'])->toBe('error');

    expect($assetA->fresh()->notes)->toBe('fmcs check');
    $this->assertNotSame('fmcs check', $assetB->fresh()->notes);
});
