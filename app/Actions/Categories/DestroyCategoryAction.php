<?php

namespace App\Actions\Categories;

use App\Exceptions\ItemStillHasAccessories;
use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasComponents;
use App\Exceptions\ItemStillHasConsumables;
use App\Exceptions\ItemStillHasLicenses;
use App\Models\Category;
use App\Models\CompanyableScope;

class DestroyCategoryAction
{
    /**
     * @throws ItemStillHasAssets
     * @throws ItemStillHasAssetModels
     * @throws ItemStillHasComponents
     * @throws ItemStillHasAccessories
     * @throws ItemStillHasLicenses
     * @throws ItemStillHasConsumables
     */
    public static function run(Category $category): bool
    {
        // Categories are global lookup records, so reference counts must span
        // every company under FMCS rather than only the caller's tenant.
        $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);

        $category->loadCount([
            'assets as assets_count' => $withoutCompanyScope,
            'accessories as accessories_count' => $withoutCompanyScope,
            'consumables as consumables_count' => $withoutCompanyScope,
            'components as components_count' => $withoutCompanyScope,
            'licenses as licenses_count' => $withoutCompanyScope,
            'models as models_count',
        ]);

        if ($category->assets_count > 0) {
            throw new ItemStillHasAssets($category);
        }
        if ($category->accessories_count > 0) {
            throw new ItemStillHasAccessories($category);
        }
        if ($category->consumables_count > 0) {
            throw new ItemStillHasConsumables($category);
        }
        if ($category->components_count > 0) {
            throw new ItemStillHasComponents($category);
        }
        if ($category->licenses_count > 0) {
            throw new ItemStillHasLicenses($category);
        }
        if ($category->models_count > 0) {
            throw new ItemStillHasAssetModels($category);
        }

        // Image file cleanup lives on the model's forceDeleted hook so
        // soft-delete + restore preserves the image reference.
        $category->delete();

        return true;
    }
}
