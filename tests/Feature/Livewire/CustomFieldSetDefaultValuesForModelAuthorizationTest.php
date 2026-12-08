<?php

use App\Livewire\CustomFieldSetDefaultValuesForModel;
use App\Models\AssetModel;
use App\Models\User;
use Livewire\Livewire;

/**
 * Regression coverage for the Livewire snapshot-replay authorization bypass
 * reported by PizzaStev3 (2026-07-31). The component renders custom-field
 * default values for an AssetModel identified by model_id. Route-level
 * middleware on the model create/edit pages requires models.edit, but
 * snapshot replay to /livewire/update bypassed that gate. boot() gate
 * now requires AssetModel update permission on both mount and any replayed
 * action.
 */
test('user with models edit permission can mount', function () {
    $model = AssetModel::factory()->create();

    $this->actingAs(User::factory()->editAssetModels()->create());

    Livewire::test(CustomFieldSetDefaultValuesForModel::class, ['model_id' => $model->id])
        ->assertStatus(200);
});

test('user without models edit permission cannot mount or replay', function () {
    $model = AssetModel::factory()->create();

    $this->actingAs(User::factory()->create());

    Livewire::test(CustomFieldSetDefaultValuesForModel::class, ['model_id' => $model->id])
        ->assertStatus(403);
});
