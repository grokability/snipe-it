<?php

namespace Tests\Feature\LicenseSeats\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Tests\TestCase;

/**
 * LicenseSeat API update responses must not serialize the raw `asset`
 * relation. The SnipeCrypt cast on encrypted custom field columns
 * decrypts during serialization, so returning the raw LicenseSeat with
 * its eager-loaded `asset` leaks plaintext to the licenses.checkout
 * holder, who the endpoint does not authorize against the target
 * asset's view permissions.
 */
class LicenseSeatUpdateEncryptedFieldDisclosureTest extends TestCase
{
    public function test_update_response_does_not_leak_encrypted_custom_field_on_assigned_asset(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$asset, $secret] = $this->assetWithEncryptedField();

        $license = License::factory()->create();
        $seat = $license->freeSeats->first();
        $seat->asset_id = $asset->id;
        $seat->save();

        // licenses.checkout is the only permission this endpoint
        // requires. No `assets.view` or
        // `assets.view.encrypted_custom_fields` on the actor.
        $actor = User::factory()->viewLicenses()->checkoutLicenses()->create();

        $response = $this->actingAsForApi($actor)
            ->patchJson(route('api.licenses.seats.update', [$license->id, $seat->id]), [])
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
