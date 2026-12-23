<?php

namespace App\Models\Builders;

use App\Models\Accessory;
use App\Models\Asset;
use App\Models\CheckoutAcceptance;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\License;
use App\Models\LicenseSeat;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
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
            return $this->whereIn('id', []);
        }

        return $this
            ->with([
                'checkoutable' => function (MorphTo $morphTo): void {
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

    public function orderByTargetName(string $order): self
    {
        $nameExpr = Setting::getSettings()?->name_display_format === 'last_first'
            ? "COALESCE(NULLIF(target_sort.display_name, ''), CONCAT(target_sort.last_name, ' ', target_sort.first_name))"
            : "COALESCE(NULLIF(target_sort.display_name, ''), CONCAT(target_sort.first_name, ' ', target_sort.last_name))";

        return $this
            ->leftJoin('users as target_sort', 'checkout_acceptances.assigned_to_id', '=', 'target_sort.id')
            ->addSelect('checkout_acceptances.*')
            ->orderByRaw($nameExpr.' '.$order);
    }

    public function orderByItemName(string $order): self
    {
        return $this->joinItemTablesForSort()
            ->orderByRaw("COALESCE(NULLIF(asset_sort.name, ''), asset_sort.asset_tag, accessory_sort.name, component_sort.name, consumable_sort.name, license_sort.name) ".$order);
    }

    public function orderByAssetTag(string $order): self
    {
        return $this->joinItemTablesForSort()
            ->orderBy('asset_sort.asset_tag', $order);
    }

    public function orderByItemCompany(string $order): self
    {
        return $this->joinItemTablesForSort()
            ->orderBy('company_sort.name', $order);
    }

    public function orderByItemCategory(string $order): self
    {
        return $this->joinItemTablesForSort()
            ->orderBy('category_sort.name', $order);
    }

    public function orderByItemModel(string $order): self
    {
        return $this->joinItemTablesForSort()
            ->orderByRaw("COALESCE(model_sort.name, NULLIF(accessory_sort.model_number, ''), NULLIF(component_sort.model_number, ''), NULLIF(consumable_sort.model_number, '')) ".$order);
    }

    /**
     * Item columns live on whichever table the checkoutable morphs
     * to, so LEFT JOIN each candidate table on (checkoutable_id,
     * checkoutable_type) and let the sort COALESCE the per-type
     * values. A row matches one item table at most, so the joins
     * don't multiply rows.
     */
    private function joinItemTablesForSort(): self
    {
        $itemTables = [
            'asset_sort' => [Asset::class, 'assets'],
            'accessory_sort' => [Accessory::class, 'accessories'],
            'component_sort' => [Component::class, 'components'],
            'consumable_sort' => [Consumable::class, 'consumables'],
            'license_seat_sort' => [LicenseSeat::class, 'license_seats'],
        ];

        foreach ($itemTables as $alias => [$type, $table]) {
            $this->leftJoin($table.' as '.$alias, function ($join) use ($alias, $type): void {
                $join->on('checkout_acceptances.checkoutable_id', '=', $alias.'.id')
                    ->where('checkout_acceptances.checkoutable_type', '=', $type);
            });
        }

        return $this
            ->leftJoin('licenses as license_sort', 'license_seat_sort.license_id', '=', 'license_sort.id')
            ->leftJoin('models as model_sort', 'asset_sort.model_id', '=', 'model_sort.id')
            ->leftJoin('companies as company_sort', 'company_sort.id', '=', DB::raw('COALESCE(asset_sort.company_id, accessory_sort.company_id, component_sort.company_id, consumable_sort.company_id, license_sort.company_id)'))
            ->leftJoin('categories as category_sort', 'category_sort.id', '=', DB::raw('COALESCE(model_sort.category_id, accessory_sort.category_id, component_sort.category_id, consumable_sort.category_id, license_sort.category_id)'))
            ->addSelect('checkout_acceptances.*');
    }
}
