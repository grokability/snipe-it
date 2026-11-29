<?php

namespace App\Actions\Manufacturers;

use App\Exceptions\ItemStillHasAccessories;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasComponents;
use App\Exceptions\ItemStillHasConsumables;
use App\Exceptions\ItemStillHasLicenses;
use App\Models\CompanyableScope;
use App\Models\Manufacturer;

class DestroyManufacturerAction
{
    /**
     * @throws ItemStillHasAssets
     * @throws ItemStillHasComponents
     * @throws ItemStillHasAccessories
     * @throws ItemStillHasLicenses
     * @throws ItemStillHasConsumables
     */
    public static function run(Manufacturer $manufacturer): bool
    {
        // Manufacturers are global lookup records, so reference counts must
        // span every company under FMCS rather than only the caller's tenant.
        $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);

        $manufacturer->loadCount([
            'assets as assets_count' => $withoutCompanyScope,
            'accessories as accessories_count' => $withoutCompanyScope,
            'consumables as consumables_count' => $withoutCompanyScope,
            'components as components_count' => $withoutCompanyScope,
            'licenses as licenses_count' => $withoutCompanyScope,
        ]);

        if ($manufacturer->assets_count > 0) {
            throw new ItemStillHasAssets($manufacturer);
        }
        if ($manufacturer->accessories_count > 0) {
            throw new ItemStillHasAccessories($manufacturer);
        }
        if ($manufacturer->consumables_count > 0) {
            throw new ItemStillHasConsumables($manufacturer);
        }
        if ($manufacturer->components_count > 0) {
            throw new ItemStillHasComponents($manufacturer);
        }
        if ($manufacturer->licenses_count > 0) {
            throw new ItemStillHasLicenses($manufacturer);
        }

        // Image file cleanup lives on the model's forceDeleted hook so
        // soft-delete + restore preserves the image reference.
        $manufacturer->delete();

        return true;
    }
}
