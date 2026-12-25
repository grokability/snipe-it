<?php

namespace Tests\Feature\CustomFields;

use App\Mcp\Tools\CreateAccessoryTool;
use App\Mcp\Tools\CreateAssetModelTool;
use App\Models\Accessory;
use App\Models\AssetModel;
use App\Models\Category;
use App\Models\Manufacturer;
use App\Models\User;
use Laravel\Mcp\Request;
use Tests\TestCase;

/**
 * The `ValidatesImageColumn` trait catches unsafe
 * image writes at setter level (and at Eloquent-Builder update time
 * via `GuardsImageColumn`). Any mass-assign of an HTML-shaped value
 * now throws a loud `RuntimeException` instead of silently landing
 * in the DB. Escape-at-sink on the five `getImageUrl` outputs remains
 * as defense-in-depth for legacy rows uploaded by pre-trait code.
 */
class ImageFieldStoredXssTest extends TestCase
{
    public function test_mcp_create_accessory_rejects_mass_assigned_image_string(): void
    {
        $this->actingAs(User::factory()->superuser()->create());

        $category = Category::factory()->forAccessories()->create();
        $payload = 'x" onerror="alert(1)';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Image columns must be written via/i');

        (new CreateAccessoryTool)->handle(new Request([
            'name' => 'XSS-Accessory',
            'qty' => 5,
            'category_id' => $category->id,
            'image' => $payload,
        ]));
    }

    public function test_mcp_create_asset_model_rejects_mass_assigned_image_string(): void
    {
        $this->actingAs(User::factory()->superuser()->create());

        $category = Category::factory()->forAssets()->create();
        $manufacturer = Manufacturer::factory()->create();
        $payload = 'x" onerror="alert(1)';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Image columns must be written via/i');

        (new CreateAssetModelTool)->handle(new Request([
            'name' => 'XSS-Model',
            'category_id' => $category->id,
            'manufacturer_id' => $manufacturer->id,
            'image' => $payload,
        ]));

    }

    public function test_accessory_get_image_url_escapes_stored_html(): void
    {
        // Simulate a legacy DB row that was planted before the fillable
        // fix, bypassing the write guard. The read-side escape at the
        // sink is defense-in-depth for that class.
        $accessory = Accessory::factory()->create();
        $accessory->setRawAttributes(array_merge(
            $accessory->getAttributes(),
            ['image' => 'x" onerror="alert(1)'],
        ));

        $url = $accessory->getImageUrl();

        $this->assertStringNotContainsString('" onerror="', $url);
        $this->assertStringContainsString('&quot; onerror=&quot;', $url);
    }

    public function test_asset_model_get_image_url_escapes_stored_html(): void
    {
        $model = AssetModel::factory()->create();
        $model->setRawAttributes(array_merge(
            $model->getAttributes(),
            ['image' => 'x" onerror="alert(1)'],
        ));

        $url = $model->getImageUrl();

        $this->assertStringNotContainsString('" onerror="', $url);
        $this->assertStringContainsString('&quot; onerror=&quot;', $url);
    }
}
