<?php

namespace Tests\Feature\Uploads;

use App\Services\ImageUploadService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Regression coverage for backslash-shape path traversal on image /
 * avatar delete sinks across model `forceDeleted` hooks. The
 * `ValidatesImageColumn` trait blocks new writes of any
 * non-service-created shape, so these tests plant the legacy value
 * via `DB::table()->update()` to simulate a row that existed before
 * the write-side invariant was installed.
 *
 * The sinks defended here are the per-model `forceDeleted` hooks on
 * models that aren't covered by the BulkDelete regression tests in
 * `tests/Feature/Console/BulkDeleteTest.php` (asset / accessory /
 * component / consumable / user avatar are tested there).
 */
class ImageDeleteBackslashTraversalTest extends TestCase
{
    /**
     * `ImageUploadService::safeFilename` is the single helper every
     * image delete sink calls. Lock its contract.
     */
    public function test_safe_filename_strips_both_slash_shapes(): void
    {
        $this->assertSame('victim.png', ImageUploadService::safeFilename('..\\barcodes\\victim.png'));
        $this->assertSame('victim.png', ImageUploadService::safeFilename('../barcodes/victim.png'));
        $this->assertSame('victim.png', ImageUploadService::safeFilename('..\\barcodes/victim.png'));
        $this->assertSame('victim.png', ImageUploadService::safeFilename('../barcodes\\victim.png'));
        $this->assertSame('legit.png', ImageUploadService::safeFilename('legit.png'));
        $this->assertSame('', ImageUploadService::safeFilename(''));
    }

    /**
     * Each entry declares (model FQCN, item-type directory, DB table).
     * These models own a `forceDeleted` hook that composes
     * `FileStorage::X->publicPath() . $model->image` for a public-disk
     * delete, and must collapse backslash traversal before
     * composition.
     *
     * Asset, Accessory, Component, Consumable, and User::avatar are
     * exercised via BulkDelete in BulkDeleteTest. This provider
     * targets the remaining models whose hooks run on direct
     * `->forceDelete()`.
     *
     * @return array<string, array{0: class-string, 1: string, 2: string}>
     */
    public static function forceDeletedModelProvider(): array
    {
        return [
            'AssetModel' => ['App\\Models\\AssetModel', 'models/', 'models'],
            'Category' => ['App\\Models\\Category', 'categories/', 'categories'],
            'Company' => ['App\\Models\\Company', 'companies/', 'companies'],
            'Department' => ['App\\Models\\Department', 'departments/', 'departments'],
            'Location' => ['App\\Models\\Location', 'locations/', 'locations'],
            'Manufacturer' => ['App\\Models\\Manufacturer', 'manufacturers/', 'manufacturers'],
            'Supplier' => ['App\\Models\\Supplier', 'suppliers/', 'suppliers'],
        ];
    }

    /**
     * @dataProvider forceDeletedModelProvider
     */
    public function test_force_delete_hook_cannot_escape_type_prefix_via_backslash(string $modelClass, string $prefix, string $table): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('barcodes/target.png', 'legitimate barcode asset');
        Storage::disk('public')->put($prefix.'target.png', 'legitimate image file for this type');

        $item = $modelClass::factory()->create();
        DB::table($table)->where('id', $item->id)->update(['image' => '..\\barcodes\\target.png']);

        $modelClass::withTrashed()->where('id', $item->id)->first()->forceDelete();

        Storage::disk('public')->assertExists('barcodes/target.png');
    }
}
