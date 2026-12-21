<?php

namespace Tests\Feature\Account\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\User;
use Tests\TestCase;

class AssignedAssetsSearchOracleTest extends TestCase
{
    public function test_search_does_not_match_the_hidden_notes_column(): void
    {
        $user = User::factory()->create();
        Asset::factory()->assignedToUser($user)->create([
            'notes' => 'MARKER-notes-7f9c3',
        ]);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => 'MARKER-notes-7f9c3']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_search_does_not_match_the_hidden_order_number_column(): void
    {
        $user = User::factory()->create();
        Asset::factory()->assignedToUser($user)->create([
            'order_number' => 'PO-MARKER-order-7f9c3',
        ]);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => 'MARKER-order-7f9c3']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_search_does_not_match_purchase_cost_for_a_user_without_self_view_purchase_cost(): void
    {
        $user = User::factory()->create();
        Asset::factory()->assignedToUser($user)->create([
            'purchase_cost' => 1234.56,
        ]);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => '1234']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_search_matches_purchase_cost_for_a_user_with_self_view_purchase_cost(): void
    {
        $user = User::factory()->create(['permissions' => '{"self.view_purchase_cost":"1"}']);
        Asset::factory()->assignedToUser($user)->create([
            'purchase_cost' => 1234.56,
        ]);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => '1234']))
            ->assertOk()
            ->assertJsonPath('total', 1);
    }

    public function test_search_does_not_match_a_custom_field_hidden_from_the_user_view(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$user, , $secret] = $this->userWithCustomFieldAsset(displayInUserView: false);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => $secret]))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    public function test_search_does_match_a_custom_field_shown_in_the_user_view(): void
    {
        $this->markIncompleteIfMySQL('Custom Fields tests do not work on MySQL');

        [$user, $asset, $value] = $this->userWithCustomFieldAsset(displayInUserView: true);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => $value]))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.id', $asset->id);
    }

    public function test_search_still_matches_the_asset_tag(): void
    {
        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create([
            'asset_tag' => 'VISIBLE-TAG-7f9c3',
        ]);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => 'VISIBLE-TAG-7f9c3']))
            ->assertOk()
            ->assertJsonPath('total', 1)
            ->assertJsonPath('rows.0.id', $asset->id);
    }

    public function test_structured_filter_shape_does_not_match_hidden_notes(): void
    {
        // The previous TextSearch scope parsed `{"column":"value"}` as
        // a structured filter and applied `LIKE %value%` on that column
        // if it was in the model-wide `$searchableAttributes`. Confirm
        // the replacement search treats the JSON as a literal string
        // instead, so a JSON-shaped request never matches a hidden
        // column's value.
        $user = User::factory()->create();
        Asset::factory()->assignedToUser($user)->create([
            'notes' => 'MARKER-notes-7f9c3',
        ]);

        $this->actingAsForApi($user)
            ->getJson(route('api.account.assets', ['search' => '{"notes":"MARKER-notes-7f9c3"}']))
            ->assertOk()
            ->assertJsonPath('total', 0);
    }

    /**
     * @return array{0: User, 1: Asset, 2: string}
     */
    private function userWithCustomFieldAsset(bool $displayInUserView): array
    {
        $secret = 'MARKER-cf-' . uniqid();
        $fieldName = 'Local admin PIN ' . uniqid();

        CustomField::factory()->create([
            'name' => $fieldName,
            'field_encrypted' => '0',
            'display_in_user_view' => $displayInUserView ? '1' : '0',
        ]);

        $field = CustomField::where('name', $fieldName)->firstOrFail();

        $fieldset = CustomFieldset::factory()->create();
        $fieldset->fields()->attach($field, ['order' => '1', 'required' => false]);

        $model = AssetModel::factory()->create(['fieldset_id' => $fieldset->id]);

        $user = User::factory()->create();
        $asset = Asset::factory()->assignedToUser($user)->create([
            'model_id' => $model->id,
            $field->db_column => $secret,
        ]);

        return [$user, $asset, $secret];
    }
}
