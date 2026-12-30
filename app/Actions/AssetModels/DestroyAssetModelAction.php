<?php

namespace App\Actions\AssetModels;

use App\Exceptions\ItemStillHasAssets;
use App\Models\AssetModel;
use App\Models\CompanyableScope;

class DestroyAssetModelAction
{
    /**
     * @throws ItemStillHasAssets
     */
    public static function run(AssetModel $model): bool
    {
        // Asset models are install-global, so the still-in-use count
        // must walk every tenant's assets. Matches
        // `DestroyStatuslabelAction` and the sibling
        // `DestroyCategoryAction` / `DestroyManufacturerAction`
        // precedents.
        $model->loadCount(['assets as assets_count' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class)]);

        if ($model->assets_count > 0) {
            throw new ItemStillHasAssets($model);
        }

        $model->delete();

        return true;
    }
}
