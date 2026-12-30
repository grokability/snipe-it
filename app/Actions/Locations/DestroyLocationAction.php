<?php

namespace App\Actions\Locations;

use App\Exceptions\ItemStillHasChildren;
use App\Models\Asset;
use App\Models\CompanyableChildScope;
use App\Models\CompanyableScope;
use App\Models\Location;
use Illuminate\Support\Facades\DB;

class DestroyLocationAction
{
    /**
     * @throws ItemStillHasChildren
     */
    public static function run(Location $location): bool
    {
        return DB::transaction(function () use ($location): bool {
            $locked = Location::withoutGlobalScope(CompanyableScope::class)
                ->whereKey($location->getKey())
                ->lockForUpdate()
                ->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $withoutCompanyScope = static fn ($query) => $query->withoutGlobalScope(CompanyableScope::class);
            $withoutCompanyChildScope = static fn ($query) => $query->withoutGlobalScope(CompanyableChildScope::class);

            $locked->loadCount([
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

            // Check live Asset rows without status filtering so archived or
            // soft-deleted status-label assets also block deletion; include
            // trashed rows only for direct assigned_to references.
            $hasAnyAsset = Asset::withoutGlobalScope(CompanyableScope::class)
                ->where(function ($q) use ($locked): void {
                    $q->where('location_id', $locked->id)
                        ->orWhere('rtd_location_id', $locked->id);
                })
                ->exists()
                || Asset::withoutGlobalScope(CompanyableScope::class)
                    ->withTrashed()
                    ->where('assigned_type', Location::class)
                    ->where('assigned_to', $locked->id)
                    ->exists();

            $hasBlocker = $hasAnyAsset
                || $locked->assigned_assets_count > 0
                || $locked->assets_count > 0
                || $locked->assigned_accessories_count > 0
                || $locked->accessories_count > 0
                || $locked->rtd_assets_count > 0
                || $locked->children_count > 0
                || $locked->users_count > 0
                || $locked->consumables_count > 0
                || $locked->components_count > 0;

            if ($hasBlocker) {
                throw new ItemStillHasChildren($locked);
            }

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete location '.$locked->id);
            }

            return true;
        });
    }
}
