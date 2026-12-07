<?php

namespace App\Models\Builders;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Gate;

/**
 * @template TModel of CheckoutAcceptance
 *
 * @extends Builder<TModel>
 */
class CheckoutAcceptanceQueryBuilder extends Builder
{
    public function forUser(User $user): self
    {
        return $this->where('assigned_to_id', $user->id);
    }

    public function pending(): self
    {
        return $this->whereNull('accepted_at')->whereNull('declined_at');
    }

    public function declined(): self
    {
        return $this->whereNull('accepted_at')->whereNotNull('declined_at');
    }

    /**
     * Narrows to acceptances whose checkoutable the current viewer
     * can `view` AND can see per FMCS. Pre-filters the morph types
     * so types the caller can't view are excluded from the query
     * entirely (no type-shape leak), and whereHasMorph lets each
     * concrete type apply its own CompanyableScope /
     * CompanyableChildScope during the join. The whole page body
     * reflects the viewer-permissioned set, including total count.
     *
     * Eager-loads enough of each checkoutable to render the
     * acceptance list (model, category, company, assignee) without
     * N+1-ing on the transformer.
     */
    public function visibleToCurrentUser(): self
    {
        $viewableTypes = array_filter(
            [Asset::class, LicenseSeat::class, Accessory::class, Component::class, Consumable::class],
            fn (string $type) => Gate::allows('view', $type === LicenseSeat::class ? License::class : $type),
        );

        if ($viewableTypes === []) {
            // whereIn against an empty array produces an empty
            // result without short-circuiting the builder chain,
            // so downstream ->get() / ->orderBy() still work. Portable
            // across MySQL / MariaDB / SQLite without the whereRaw
            // escape hatch.
            return $this->whereIn('checkout_acceptances.id', []);
        }

        return $this
            ->with([
                'checkoutable' => function (MorphTo $morphTo) {
                    $morphTo->withTrashed()->morphWith([
                        Asset::class => ['model.category', 'assignedTo', 'company'],
                        Accessory::class => ['category', 'checkouts', 'company'],
                        LicenseSeat::class => ['user', 'license.company', 'license.category'],
                        Component::class => ['assignedTo', 'category', 'company'],
                        Consumable::class => ['category', 'company'],
                    ]);
                },
                'assignedTo' => fn ($q) => $q->withTrashed(),
            ])
            ->whereHasMorph('checkoutable', $viewableTypes);
    }

    /**
     * Applies the ordering a bs-table header click asks for.
     *
     * The /unaccepted-acceptances table is server-side paginated, so
     * bootstrap-table sends `sort` / `order` and expects the API to
     * order before skip/take. Field names are the presenter's:
     * dotted fields arrive as-is (company.name) and the nested-object
     * columns arrive via their sortName (item.name, target.name,
     * checked_out_by.name).
     *
     * checked_out_by has no column to order by — the transformer
     * resolves the checkout admin from the matching action_log row
     * per acceptance — so it, and anything unrecognized, keeps the
     * default newest-first order.
     */
    public function orderBySortField(?string $sort, string $order = 'desc'): self
    {
        $order = $order === 'asc' ? 'asc' : 'desc';

        return match ($sort) {
            'created_at' => $this->orderBy('checkout_acceptances.created_at', $order),
            'deleted_at' => $this->orderBy('checkout_acceptances.deleted_at', $order),
            // days_pending is derived from created_at in the
            // transformer (full days between checkout and now), so
            // the most-pending rows are simply the oldest checkouts:
            // the direction flips against created_at.
            'days_pending' => $this->orderBy('checkout_acceptances.created_at', $order === 'asc' ? 'desc' : 'asc'),
            'target.name' => $this->addSelect('checkout_acceptances.*')
                ->leftJoin('users as assignees_sort', 'assignees_sort.id', '=', 'checkout_acceptances.assigned_to_id')
                ->orderBy('assignees_sort.first_name', $order)
                ->orderBy('assignees_sort.last_name', $order),
            'asset_tag' => $this->joinCheckoutableTables()
                ->orderBy('assets_sort.asset_tag', $order),
            // Assets fall back to their tag when name is empty,
            // mirroring orderByPolymorphicItemName on Actionlog.
            'item.name' => $this->joinCheckoutableTables()
                ->orderByRaw('COALESCE(NULLIF(assets_sort.name, \'\'), assets_sort.asset_tag, accessories_sort.name, components_sort.name, consumables_sort.name, licenses_sort.name) '.$order),
            'model.name' => $this->joinCheckoutableTables()
                ->joinAssetModelTable()
                ->orderByRaw('COALESCE(asset_models_sort.name, accessories_sort.model_number, components_sort.model_number, consumables_sort.model_number) '.$order),
            'category.name' => $this->joinCheckoutableTables()
                ->joinAssetModelTable()
                ->joinCategoryTables()
                ->orderByRaw('COALESCE(asset_categories_sort.name, accessory_categories_sort.name, component_categories_sort.name, consumable_categories_sort.name, license_categories_sort.name) '.$order),
            'company.name' => $this->joinCheckoutableTables()
                ->joinCompanyTables()
                ->orderByRaw('COALESCE(asset_companies_sort.name, accessory_companies_sort.name, component_companies_sort.name, consumable_companies_sort.name, license_companies_sort.name) '.$order),
            default => $this->orderByDesc('checkout_acceptances.created_at'),
        };
    }

    /**
     * Left-joins every checkoutable type's table (plus the license
     * behind a seat) so a sort can reach the per-type name / tag /
     * company / category columns. The checkoutable_type condition on
     * each join means an acceptance only ever matches the one table
     * its item actually lives in, so the joins cannot multiply rows
     * or change the total count.
     *
     * Raw joins ignore the item models' global scopes on purpose:
     * the transformer renders trashed items too, and
     * visibleToCurrentUser() has already decided which rows the
     * viewer may see before any ordering is applied.
     */
    private function joinCheckoutableTables(): self
    {
        $joinForType = function (string $table, string $type) {
            return function ($join) use ($table, $type) {
                $join->on('checkout_acceptances.checkoutable_id', '=', $table.'.id')
                    ->where('checkout_acceptances.checkoutable_type', '=', $type);
            };
        };

        return $this
            ->addSelect('checkout_acceptances.*')
            ->leftJoin('assets as assets_sort', $joinForType('assets_sort', Asset::class))
            ->leftJoin('accessories as accessories_sort', $joinForType('accessories_sort', Accessory::class))
            ->leftJoin('components as components_sort', $joinForType('components_sort', Component::class))
            ->leftJoin('consumables as consumables_sort', $joinForType('consumables_sort', Consumable::class))
            ->leftJoin('license_seats as license_seats_sort', $joinForType('license_seats_sort', LicenseSeat::class))
            ->leftJoin('licenses as licenses_sort', 'licenses_sort.id', '=', 'license_seats_sort.license_id');
    }

    private function joinAssetModelTable(): self
    {
        return $this->leftJoin('models as asset_models_sort', 'asset_models_sort.id', '=', 'assets_sort.model_id');
    }

    private function joinCategoryTables(): self
    {
        return $this
            ->leftJoin('categories as asset_categories_sort', 'asset_categories_sort.id', '=', 'asset_models_sort.category_id')
            ->leftJoin('categories as accessory_categories_sort', 'accessory_categories_sort.id', '=', 'accessories_sort.category_id')
            ->leftJoin('categories as component_categories_sort', 'component_categories_sort.id', '=', 'components_sort.category_id')
            ->leftJoin('categories as consumable_categories_sort', 'consumable_categories_sort.id', '=', 'consumables_sort.category_id')
            ->leftJoin('categories as license_categories_sort', 'license_categories_sort.id', '=', 'licenses_sort.category_id');
    }

    private function joinCompanyTables(): self
    {
        return $this
            ->leftJoin('companies as asset_companies_sort', 'asset_companies_sort.id', '=', 'assets_sort.company_id')
            ->leftJoin('companies as accessory_companies_sort', 'accessory_companies_sort.id', '=', 'accessories_sort.company_id')
            ->leftJoin('companies as component_companies_sort', 'component_companies_sort.id', '=', 'components_sort.company_id')
            ->leftJoin('companies as consumable_companies_sort', 'consumable_companies_sort.id', '=', 'consumables_sort.company_id')
            ->leftJoin('companies as license_companies_sort', 'license_companies_sort.id', '=', 'licenses_sort.company_id');
    }

}
