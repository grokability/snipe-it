<?php

namespace App\Actions\Companies;

use App\Exceptions\ItemStillHasAccessories;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasChildCompanies;
use App\Exceptions\ItemStillHasComponents;
use App\Exceptions\ItemStillHasConsumables;
use App\Exceptions\ItemStillHasLicenses;
use App\Exceptions\ItemStillHasUsers;
use App\Models\Company;
use Illuminate\Support\Facades\DB;

class DestroyCompanyAction
{
    /**
     * @throws ItemStillHasAssets
     * @throws ItemStillHasAccessories
     * @throws ItemStillHasLicenses
     * @throws ItemStillHasComponents
     * @throws ItemStillHasConsumables
     * @throws ItemStillHasUsers
     * @throws ItemStillHasChildCompanies
     */
    public static function run(Company $company): bool
    {
        return DB::transaction(function () use ($company): bool {
            $locked = Company::whereKey($company->getKey())
                ->lockForUpdate()
                ->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $locked->loadCount([
                'assets as assets_count',
                'accessories as accessories_count',
                'licenses as licenses_count',
                'components as components_count',
                'consumables as consumables_count',
                'users as users_count',
                // Self-relation: children() drops CompanyableScope (which hardcodes
                // companies.id and collides with Eloquent's laravel_reserved_0
                // alias). Match that here or the count aliases fight the scope.
                'children as children_count' => fn ($q) => $q->withoutGlobalScopes(),
            ]);

            if ($locked->assets_count > 0) {
                throw new ItemStillHasAssets($locked);
            }

            if ($locked->accessories_count > 0) {
                throw new ItemStillHasAccessories($locked);
            }

            if ($locked->licenses_count > 0) {
                throw new ItemStillHasLicenses($locked);
            }

            if ($locked->components_count > 0) {
                throw new ItemStillHasComponents($locked);
            }

            if ($locked->consumables_count > 0) {
                throw new ItemStillHasConsumables($locked);
            }

            if ($locked->users_count > 0) {
                throw new ItemStillHasUsers($locked);
            }

            if ($locked->children_count > 0) {
                throw new ItemStillHasChildCompanies($locked);
            }

            // Image file cleanup lives on the model's forceDeleted hook so
            // soft-delete + restore preserves the image reference.
            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete company '.$locked->id);
            }

            return true;
        });
    }
}
