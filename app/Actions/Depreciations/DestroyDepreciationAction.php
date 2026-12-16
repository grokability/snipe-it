<?php

namespace App\Actions\Depreciations;

use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasLicenses;
use App\Models\CompanyableScope;
use App\Models\Depreciation;

class DestroyDepreciationAction
{
    /**
     * @throws ItemStillHasAssets
     * @throws ItemStillHasAssetModels
     * @throws ItemStillHasLicenses
     */
    public static function run(Depreciation $depreciation): bool
    {
        // Depreciations are global lookup records, so reference counts
        // must span every company under FMCS rather than only the
        // caller's tenant.
        $withoutCompanyScope = static fn($query) => $query->withoutGlobalScope(CompanyableScope::class);

        $depreciation->loadCount([
            'assets as assets_count' => $withoutCompanyScope,
            'models as models_count',
            'licenses as licenses_count' => $withoutCompanyScope,
        ]);

        if ($depreciation->assets_count > 0) {
            throw new ItemStillHasAssets($depreciation);
        }

        if ($depreciation->models_count > 0) {
            throw new ItemStillHasAssetModels($depreciation);
        }

        if ($depreciation->licenses_count > 0) {
            throw new ItemStillHasLicenses($depreciation);
        }

        // Depreciation is not soft-deleted; this is a hard delete.
        $depreciation->delete();

        return true;
    }
}
