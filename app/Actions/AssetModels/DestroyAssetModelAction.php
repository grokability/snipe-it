<?php

namespace App\Actions\AssetModels;

use App\Exceptions\ItemStillHasAssets;
use App\Models\AssetModel;
use App\Models\CompanyableScope;
use Illuminate\Support\Facades\DB;

class DestroyAssetModelAction
{
    /**
     * @throws ItemStillHasAssets
     */
    public static function run(AssetModel $model): bool
    {
        return DB::transaction(function () use ($model): bool {
            $locked = AssetModel::whereKey($model->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $locked->loadCount(['assets as assets_count' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class)]);

            if ($locked->assets_count > 0) {
                throw new ItemStillHasAssets($locked);
            }

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete asset model '.$locked->id);
            }

            return true;
        });
    }
}
