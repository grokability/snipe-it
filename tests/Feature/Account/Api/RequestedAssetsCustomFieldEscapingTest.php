<?php

namespace Tests\Feature\Account\Api;

use App\Models\Asset;
use App\Models\AssetModel;
use App\Models\CheckoutRequest;
use App\Models\CustomField;
use App\Models\User;
use Tests\TestCase;

/**
 * Regression: the /account/requested page declares its custom-field
 * columns without a bs-table formatter, so cell values render as raw
 * HTML. The API that feeds the table must emit each value already
 * escaped at the source. Sibling surfaces route through
 * CustomFieldValuesTransformer, which escapes. This payload has its
 * own loop.
 */
class RequestedAssetsCustomFieldEscapingTest extends TestCase
{
    public function test_custom_field_values_are_html_escaped_in_the_response(): void
    {
        $field = CustomField::factory()->create(['show_in_requestable_list' => true]);
        $model = AssetModel::factory()->hasMultipleCustomFields([$field])->create();
        $asset = Asset::factory()->for($model, 'model')->create();

        // custom_fill uses the active user's canEdit gate, so write as
        // a superuser. The payload is what the actor stored, not what
        // the viewer did.
        $this->actingAs(User::factory()->superuser()->create());
        $asset->custom_fill([$field->db_column => '<img src=x onerror=alert(1)>']);
        $asset->save();

        $victim = User::factory()->create();
        CheckoutRequest::factory()->forAsset()->create([
            'user_id' => $victim->id,
            'requestable_id' => $asset->id,
        ]);

        $response = $this->actingAsForApi($victim)
            ->getJson(route('api.assets.requested'))
            ->assertOk();

        $row = $response->json('rows.0');
        $cell = $row['custom_fields.'.$field->db_column] ?? null;

        $this->assertIsString($cell);
        $this->assertStringNotContainsString('<img', $cell, 'Raw HTML must not reach the response.');
        $this->assertStringContainsString('&lt;img', $cell);
    }

    public function test_non_string_custom_field_values_pass_through_untouched(): void
    {
        // Numeric / null custom-field values must not be stringified by
        // the escape helper. Only string values go through e().
        $field = CustomField::factory()->create(['show_in_requestable_list' => true]);
        $model = AssetModel::factory()->hasMultipleCustomFields([$field])->create();
        $asset = Asset::factory()->for($model, 'model')->create();

        $victim = User::factory()->create();
        CheckoutRequest::factory()->forAsset()->create([
            'user_id' => $victim->id,
            'requestable_id' => $asset->id,
        ]);

        $response = $this->actingAsForApi($victim)
            ->getJson(route('api.assets.requested'))
            ->assertOk();

        $row = $response->json('rows.0');

        $this->assertArrayHasKey('custom_fields.'.$field->db_column, $row);
        $this->assertNull($row['custom_fields.'.$field->db_column]);
    }
}
