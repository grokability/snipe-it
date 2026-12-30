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
use Illuminate\Support\Facades\DB;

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
        return DB::transaction(function () use ($supplier): bool {
            $locked = Supplier::whereKey($supplier->getKey())->lockForUpdate()->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);
            $withoutCompanyChildScope = static fn ($query) => $query->withoutGlobalScope(CompanyableChildScope::class);

            $locked->loadCount([
                'maintenances as maintenances_count' => $withoutCompanyChildScope,
                'assets as assets_count' => $withoutCompanyScope,
                'licenses as licenses_count' => $withoutCompanyScope,
                'accessories as accessories_count' => $withoutCompanyScope,
                'consumables as consumables_count' => $withoutCompanyScope,
                'components as components_count' => $withoutCompanyScope,
            ]);
            if ($locked->assets_count > 0) {
                throw new ItemStillHasAssets($locked);
            }

            if ($locked->maintenances_count > 0) {
                throw new ItemStillHasMaintenances($locked);
            }

            if ($locked->licenses_count > 0) {
                throw new ItemStillHasLicenses($locked);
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

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete supplier '.$locked->id);
            }

            return true;
        });
    }
}
