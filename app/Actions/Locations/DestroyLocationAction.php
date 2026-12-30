<?php

namespace App\Actions\Locations;

use App\Exceptions\ItemStillHasChildren;
use App\Models\CompanyableChildScope;
use App\Models\CompanyableScope;
use App\Models\Location;

class DestroyLocationAction
{
    /**
     * @throws ItemStillHasChildren
     */
    public static function run(Location $location): bool
    {
        $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);
        $withoutCompanyChildScope = static fn ($query) => $query->withoutGlobalScope(CompanyableChildScope::class);

        $location->loadCount([
            'assignedAssets as assigned_assets_count' => $withoutCompanyScope,
            'assets as assets_count' => $withoutCompanyScope,
            'assignedAccessories as assigned_accessories_count' => $withoutCompanyChildScope,
            'accessories as accessories_count' => $withoutCompanyScope,
            'rtd_assets as rtd_assets_count' => $withoutCompanyScope,
            'children as children_count' => $withoutCompanyScope,
            'users as users_count' => $withoutCompanyScope,
            'consumables as consumables_count' => $withoutCompanyScope,
            'components as components_count' => $withoutCompanyScope,
        ]);

        if (! $location->isDeletable()) {
            throw new ItemStillHasChildren($location);
        }

        $location->delete();

        return true;
    }
}
