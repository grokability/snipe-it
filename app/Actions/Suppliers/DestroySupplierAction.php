<?php

namespace App\Actions\Suppliers;

use App\Exceptions\ItemStillHasAccessories;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasComponents;
use App\Exceptions\ItemStillHasConsumables;
use App\Exceptions\ItemStillHasLicenses;
use App\Exceptions\ItemStillHasMaintenances;
use App\Models\CompanyableChildScope;
use App\Models\CompanyableScope;
use App\Models\Supplier;

class DestroySupplierAction
{
    /**
     * @throws ItemStillHasLicenses
     * @throws ItemStillHasAssets
     * @throws ItemStillHasMaintenances
     * @throws ItemStillHasAccessories
     * @throws ItemStillHasConsumables
     * @throws ItemStillHasComponents
     */
    public static function run(Supplier $supplier): bool
    {
        // Suppliers are global lookup records, so reference counts must span
        // every company under FMCS rather than only the caller's tenant.
        $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);
        $withoutCompanyChildScope = static fn ($query) => $query->withoutGlobalScope(CompanyableChildScope::class);

        $supplier->loadCount([
            'maintenances as maintenances_count' => $withoutCompanyChildScope,
            'assets as assets_count' => $withoutCompanyScope,
            'licenses as licenses_count' => $withoutCompanyScope,
            'accessories as accessories_count' => $withoutCompanyScope,
            'consumables as consumables_count' => $withoutCompanyScope,
            'components as components_count' => $withoutCompanyScope,
        ]);
        if ($supplier->assets_count > 0) {
            throw new ItemStillHasAssets($supplier);
        }

        if ($supplier->maintenances_count > 0) {
            throw new ItemStillHasMaintenances($supplier);
        }

        if ($supplier->licenses_count > 0) {
            throw new ItemStillHasLicenses($supplier);
        }

        if ($supplier->accessories_count > 0) {
            throw new ItemStillHasAccessories($supplier);
        }

        if ($supplier->consumables_count > 0) {
            throw new ItemStillHasConsumables($supplier);
        }

        if ($supplier->components_count > 0) {
            throw new ItemStillHasComponents($supplier);
        }

        // Image file cleanup lives on the model's forceDeleted hook so
        // soft-delete + restore preserves the image reference.
        $supplier->delete();

        return true;
    }
}
