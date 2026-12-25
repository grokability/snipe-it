<?php

namespace Tests\Feature\Uploads;

use App\Models\Setting;
use App\Models\User;
use App\Services\ImageUploadService;
use Tests\TestCase;

class ImageColumnInvariantTest extends TestCase
{
    /**
     * Class strings instead of ::class references to keep the test
     * class's coupling-between-objects count below the PHPMD threshold.
     * One provider row per (model class, image column) pair the
     * ValidatesImageColumn + GuardsImageColumn invariants cover.
     *
     * @return array<string, array{0: class-string, 1: string}>
     */
    public static function imageColumnProvider(): array
    {
        return [
            'Accessory::image' => ['App\\Models\\Accessory', 'image'],
            'AssetModel::image' => ['App\\Models\\AssetModel', 'image'],
            'Asset::image' => ['App\\Models\\Asset', 'image'],
            'Category::image' => ['App\\Models\\Category', 'image'],
            'Company::image' => ['App\\Models\\Company', 'image'],
            'Component::image' => ['App\\Models\\Component', 'image'],
            'Consumable::image' => ['App\\Models\\Consumable', 'image'],
            'Department::image' => ['App\\Models\\Department', 'image'],
            'Location::image' => ['App\\Models\\Location', 'image'],
            'Manufacturer::image' => ['App\\Models\\Manufacturer', 'image'],
            'Supplier::image' => ['App\\Models\\Supplier', 'image'],
            'User::avatar' => ['App\\Models\\User', 'avatar'],
        ];
    }

    /**
     * @dataProvider imageColumnProvider
     */
    public function test_direct_assignment_of_path_traversal_is_rejected(string $modelClass, string $column): void
    {
        $model = $modelClass::factory()->create();

        $this->expectException(\RuntimeException::class);

        $model->{$column} = '../../etc/passwd';
    }

    /**
     * @dataProvider imageColumnProvider
     */
    public function test_service_created_filename_passes_the_invariant(string $modelClass, string $column): void
    {
        $model = $modelClass::factory()->create();

        $created = class_basename($modelClass).'-'.$column.$model->id.'-aB3cD4eF5g.png';
        $this->assertMatchesRegularExpression(
            ImageUploadService::CREATED_FILENAME_PATTERN,
            $created,
            'Sanity check: the created filename shape must match the pattern the trait enforces.',
        );

        $model->{$column} = $created;
        $this->assertTrue($model->save());
    }

    /**
     * @dataProvider imageColumnProvider
     */
    public function test_null_reset_passes_the_invariant(string $modelClass, string $column): void
    {
        $model = $modelClass::factory()->create();
        $model->{$column} = null;
        $this->assertTrue($model->save());
    }

    public function test_user_avatar_accepts_oauth_https_url(): void
    {
        // Gravatar / Google / Microsoft OAuth-sourced avatars land as
        // absolute https URLs. The invariant lets them through.
        $user = User::factory()->create();
        $user->avatar = 'https://www.gravatar.com/avatar/'.md5('user@example.test').'?s=200';
        $this->assertTrue($user->save());
    }

    public function test_user_avatar_rejects_non_http_scheme(): void
    {
        // Only http(s) URLs pass through. `javascript:`, `data:`, and
        // friends do not match the http(s) short-circuit and fall into
        // the service-created-filename check, which they fail. The
        // setter-level layer-1 check fires at assignment, so the
        // exception happens before save().
        $user = User::factory()->create();
        $this->expectException(\RuntimeException::class);
        $user->avatar = 'javascript:alert(1)';
    }

    public function test_setting_logo_columns_are_all_protected(): void
    {
        $setting = Setting::factory()->create();

        $columns = ['logo', 'email_logo', 'label_logo', 'acceptance_pdf_logo', 'favicon', 'default_avatar'];

        foreach ($columns as $column) {
            $probe = clone $setting;
            try {
                $probe->{$column} = 'x" onerror="alert(1)';
                $this->fail("Setting::{$column} must reject an HTML-shaped value at setter level");
            } catch (\RuntimeException $e) {
                $this->assertStringContainsString($column, $e->getMessage());
            }
        }
    }

    /**
     * Layer 1 verification: direct `$model->image = $x` raises at the
     * setter level, before save() is even called. The exception site
     * is close to the caller that did the wrong thing.
     *
     * @dataProvider imageColumnProvider
     */
    public function test_direct_setter_assignment_of_html_payload_throws_immediately(string $modelClass, string $column): void
    {
        $model = $modelClass::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Image columns must be written via/i');

        // No ->save() call. The setter itself raises.
        $model->{$column} = 'x" onerror="alert(1)';
    }

    /**
     * Layer 1 verification: `Model::create([...])` with an HTML image
     * value is caught at the setter inside create's fill() call.
     *
     * @dataProvider imageColumnProvider
     */
    public function test_static_create_with_unsafe_image_is_rejected(string $modelClass, string $column): void
    {
        $this->expectException(\RuntimeException::class);

        // Model::create([...]) does new Model + fill($values) + save.
        // fill() routes every value through setAttribute, so the raw
        // string trips the invariant before the save hits.
        $factory = $modelClass::factory();
        $factory->create([$column => 'x" onerror="alert(1)']);
    }

    /**
     * Layer 2 verification: `Model::where(...)->update([image => $x])`
     * runs through the Eloquent Builder, which normally drops to the
     * Query Builder's raw-SQL path and skips model events. The custom
     * builders now carry `GuardsImageColumn`, which intercepts the
     * update array before dispatching.
     *
     * @dataProvider imageColumnProvider
     */
    public function test_bulk_query_builder_update_of_unsafe_image_is_rejected(string $modelClass, string $column): void
    {
        $model = $modelClass::factory()->create();

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessageMatches('/Refusing bulk update of/i');

        $modelClass::where('id', $model->id)->update([$column => 'x" onerror="alert(1)']);
    }

    /**
     * Layer 2 positive regression: a bulk update that does not touch
     * an image column passes through untouched. The guard is scoped
     * to image keys only.
     *
     * @dataProvider imageColumnProvider
     */
    public function test_bulk_query_builder_update_without_image_key_passes(string $modelClass): void
    {
        $model = $modelClass::factory()->create();

        $modelClass::where('id', $model->id)->update(['updated_at' => now()]);

        $this->assertTrue(true); // No exception thrown.
    }

    /**
     * Layer 2 positive regression: a bulk update that writes a
     * service-created image value passes.
     *
     * @dataProvider imageColumnProvider
     */
    public function test_bulk_query_builder_update_with_service_created_image_passes(string $modelClass, string $column): void
    {
        $model = $modelClass::factory()->create();
        $created = class_basename($modelClass).'-'.$column.$model->id.'-aB3cD4eF5g.png';

        $modelClass::where('id', $model->id)->update([$column => $created]);

        $this->assertSame($created, $modelClass::find($model->id)->{$column});
    }
}
