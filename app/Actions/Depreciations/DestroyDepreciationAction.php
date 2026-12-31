<?php

namespace App\Actions\Depreciations;

use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasLicenses;
use App\Models\CompanyableScope;
use App\Models\Depreciation;
use Illuminate\Support\Facades\DB;

class DestroyDepreciationAction
{
    /**
     * @throws ItemStillHasAssets
     * @throws ItemStillHasAssetModels
     * @throws ItemStillHasLicenses
     */
    public static function run(Depreciation $depreciation): bool
    {
        return DB::transaction(function () use ($depreciation): bool {
            $locked = Depreciation::whereKey($depreciation->getKey())->lockForUpdate()->first();
            if (! $locked) {
                return false;
            }

            $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);

            $locked->loadCount([
                'assets as assets_count' => $withoutCompanyScope,
                'models as models_count',
                'licenses as licenses_count' => $withoutCompanyScope,
            ]);

            if ($locked->assets_count > 0) {
                throw new ItemStillHasAssets($locked);
            }

            if ($locked->models_count > 0) {
                throw new ItemStillHasAssetModels($locked);
            }

            if ($locked->licenses_count > 0) {
                throw new ItemStillHasLicenses($locked);
            }

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete depreciation '.$locked->id);
            }

            return true;
        });
    }
}
