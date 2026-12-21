<?php

namespace Tests\Feature\CustomFields;

use App\Models\Asset;
use App\Models\CustomField;
use App\Models\CustomFieldset;
use App\Models\User;
use Tests\TestCase;

/**
 * GHSA-3585-whhh-v4hj: three Blade templates printed the per-field
 * validation error for a custom field via raw `<?php echo ... ?>` /
 * `<?php print ... ?>`, bypassing Blade's auto-escape. The error
 * message is built from the custom-field name through
 * `HasAndValidatesCustomFields::getValidationAttributeNames`, and
 * `customfields.create` / `customfields.edit` holders can set the
 * field name to arbitrary HTML. The asset edit form (`custom_fields_form`)
 * is reachable by one click on Checkout / Checkin / Audit of an asset
 * whose fieldset includes a required field that the stored value
 * fails. Same source as the earlier GHSA-p9h3-gvpq-5539 asset-list
 * column-header sink, missed on these three edit-form sinks.
 *
 * Tests pin the blade-level escape: a field with an HTML-shaped name
 * triggers a validation error on save, and the response body must
 * contain the escaped form of the payload rather than the raw tags.
 */
class CustomFieldNameInValidationErrorXssTest extends TestCase
{
    public function test_custom_field_name_is_escaped_in_the_single_asset_edit_form_validation_error(): void
    {
        $payload = '<img src=x onerror=alert(1)>';

        $field = CustomField::factory()->create([
            'name' => $payload,
            'element' => 'text',
            'format' => 'ANY',
        ]);

        // Create the asset first (no required field in the fieldset
        // yet), then flip the fieldset-pivot `required` flag so a
        // subsequent save of that asset fails validation because the
        // required field is blank.
        $fieldset = CustomFieldset::factory()->create();
        $assetModel = \App\Models\AssetModel::factory()->create(['fieldset_id' => $fieldset->id]);
        $asset = Asset::factory()->create(['model_id' => $assetModel->id]);
        $fieldset->fields()->attach($field, ['order' => '1', 'required' => true]);

        $this->actingAs(User::factory()->superuser()->create())
            ->from(route('hardware.edit', ['asset' => $asset->id]))
            ->put(route('hardware.update', ['asset' => $asset->id]), [
                'asset_tag' => $asset->asset_tag,
                'model_id' => $assetModel->id,
                'status_id' => $asset->status_id,
                $field->db_column => '',
            ])
            ->assertRedirect(route('hardware.edit', ['asset' => $asset->id]));

        $html = $this->followingRedirects()
            ->get(route('hardware.edit', ['asset' => $asset->id]))
            ->getContent();

        // The raw `<img onerror=...>` tag must not appear in the
        // rendered edit form. Blade's `{{ }}` escapes `<`, `>`, `"`,
        // `'` and `&` to their HTML entities, so the escaped payload
        // is what lands in the response.
        $this->assertStringNotContainsString($payload, $html);
        $this->assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
    }
}
