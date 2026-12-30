<?php

namespace App\Actions\Manufacturers;

use App\Exceptions\ItemStillHasAccessories;
use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasComponents;
use App\Exceptions\ItemStillHasConsumables;
use App\Exceptions\ItemStillHasLicenses;
use App\Models\CompanyableScope;
use App\Models\Manufacturer;
use Illuminate\Support\Facades\DB;

class DestroyManufacturerAction
{
    /**
     * @throws ItemStillHasAssets
     * @throws ItemStillHasAssetModels
     * @throws ItemStillHasComponents
     * @throws ItemStillHasAccessories
     * @throws ItemStillHasLicenses
     * @throws ItemStillHasConsumables
     */
    public static function run(Manufacturer $manufacturer): bool
    {
        return DB::transaction(function () use ($manufacturer): bool {
            $locked = Manufacturer::whereKey($manufacturer->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);

            $locked->loadCount([
                'assets as assets_count' => $withoutCompanyScope,
                'models as models_count',
                'accessories as accessories_count' => $withoutCompanyScope,
                'consumables as consumables_count' => $withoutCompanyScope,
                'components as components_count' => $withoutCompanyScope,
                'licenses as licenses_count' => $withoutCompanyScope,
            ]);

            if ($locked->assets_count > 0) {
                throw new ItemStillHasAssets($locked);
            }
            if ($locked->models_count > 0) {
                throw new ItemStillHasAssetModels($locked);
            }
            if ($locked->accessories_count > 0) {
                throw new ItemStillHasAccessories($locked);
            }
            if ($locked->consumables_count > 0) {
                throw new ItemStillHasConsumables($locked);
            }
            if ($locked->components_count > 0) {
                throw new ItemStillHasComponents($locked);
            }
            if ($locked->licenses_count > 0) {
                throw new ItemStillHasLicenses($locked);
            }

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete manufacturer '.$locked->id);
            }

            return true;
        });
    }
}
