<?php

namespace Tests\Feature\Assets\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\Statuslabel;
use App\Models\User;
use Tests\TestCase;

/**
 * Asset API store / update / bulk-update responses must not serialize
 * the raw `assigned` morphTo relation on write. The SnipeCrypt cast on
 * encrypted custom field columns decrypts during serialization, so any
 * path that returns an Asset with its freshly-associated target in the
 * `assigned` relation leaks plaintext to callers who lack
 * `assets.view.encrypted_custom_fields` on the target asset.
 */
class AssetWriteResponseEncryptedFieldDisclosureTest extends TestCase
{
    public function test_store_with_assigned_asset_does_not_leak_encrypted_custom_field_on_target(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$victim, $secret] = $this->assetWithEncryptedField();

        $status = Statuslabel::factory()->rtd()->create();
        $model = AssetModel::factory()->create();

        // Actor has `assets.create` + `assets.checkout` and view on
        // assets, but NOT `assets.view.encrypted_custom_fields`.
        $actor = User::factory()->viewAssets()->createAssets()->checkoutAssets()->create();

        $response = $this->actingAsForApi($actor)
            ->postJson(route('api.assets.store'), [
                'asset_tag' => 'ATTACKER-STORE-'.uniqid(),
                'model_id' => $model->id,
                'status_id' => $status->id,
                'assigned_asset' => $victim->id,
            ])
            ->assertOk();

        $this->assertStringNotContainsString($secret, $response->getContent());
    }

    public function test_update_with_assigned_asset_does_not_leak_encrypted_custom_field_on_target(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$victim, $secret] = $this->assetWithEncryptedField();

        $attackerAsset = Asset::factory()->create();

        $actor = User::factory()->viewAssets()->editAssets()->checkoutAssets()->create();

        $response = $this->actingAsForApi($actor)
            ->patchJson(route('api.assets.update', $attackerAsset->id), [
                'assigned_asset' => $victim->id,
            ])
            ->assertOk();

        $this->assertStringNotContainsString($secret, $response->getContent());
    }

    public function test_bulk_update_with_assigned_asset_does_not_leak_encrypted_custom_field_on_target(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$victim, $secret] = $this->assetWithEncryptedField();

        $attackerAsset = Asset::factory()->create();

        $actor = User::factory()->viewAssets()->editAssets()->checkoutAssets()->create();

        $response = $this->actingAsForApi($actor)
            ->patchJson(route('api.assets.bulk-update'), [
                'ids' => [$attackerAsset->id],
                'assigned_asset' => $victim->id,
            ])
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
