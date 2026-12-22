<?php

namespace Tests\Feature\Maintenances\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\User;
use Tests\TestCase;

/**
 * Maintenance API store / update / destroy responses must not serialize
 * the raw `asset` relation on write. The SnipeCrypt cast on encrypted
 * custom field columns decrypts during serialization, so any path that
 * returns the Maintenance model directly leaks the plaintext to callers
 * who lack `assets.view.encrypted_custom_fields`.
 */
class MaintenanceWriteResponseEncryptedFieldDisclosureTest extends TestCase
{
    public function test_store_response_does_not_leak_encrypted_custom_field_to_caller_without_view_encrypted(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$asset, $secret] = $this->assetWithEncryptedField();
        MaintenanceType::factory()->create();

        $actor = User::factory()->viewAssets()->editAssets()->create();

        $response = $this->actingAsForApi($actor)
            ->postJson(route('api.maintenances.store'), [
                'asset_id' => $asset->id,
                'maintenance_type_id' => MaintenanceType::first()->id,
                'name' => 'MX',
                'start_date' => '2026-12-01',
                'is_warranty' => 0,
            ])
            ->assertOk();

        $this->assertStringNotContainsString($secret, $response->getContent());
    }

    public function test_update_response_does_not_leak_encrypted_custom_field_to_caller_without_view_encrypted(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$asset, $secret] = $this->assetWithEncryptedField();
        $maintenance = Maintenance::factory()->for($asset)->create();

        $actor = User::factory()->viewAssets()->editAssets()->create();

        $response = $this->actingAsForApi($actor)
            ->patchJson(route('api.maintenances.update', $maintenance), [
                'name' => 'renamed',
            ])
            ->assertOk();

        $this->assertStringNotContainsString($secret, $response->getContent());
    }

    public function test_destroy_response_does_not_leak_encrypted_custom_field_to_caller_without_view_encrypted(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$asset, $secret] = $this->assetWithEncryptedField();
        $maintenance = Maintenance::factory()->for($asset)->create();

        $actor = User::factory()->viewAssets()->editAssets()->create();

        $response = $this->actingAsForApi($actor)
            ->deleteJson(route('api.maintenances.destroy', $maintenance))
            ->assertOk();

        $this->assertStringNotContainsString($secret, $response->getContent());
    }

    /**
     * @return array{0: Asset, 1: string}
     */
    private function assetWithEncryptedField(): array
    {
        $secret = 'ENC-SECRET-'.uniqid();
        $fieldName = 'Encrypted '.uniqid();

        CustomField::factory()->create([
            'name' => $fieldName,
            'field_encrypted' => '1',
        ]);

        $field = CustomField::where('name', $fieldName)->firstOrFail();

        $fieldset = CustomFieldset::factory()->create();
        $fieldset->fields()->attach($field, ['order' => '1', 'required' => false]);

        $model = AssetModel::factory()->create(['fieldset_id' => $fieldset->id]);

        $asset = Asset::factory()->create([
            'model_id' => $model->id,
            $field->db_column => $secret,
        ]);

        return [$asset, $secret];
    }
}
