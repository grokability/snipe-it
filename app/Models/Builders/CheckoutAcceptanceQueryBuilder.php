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
     * Server-side sort for the /unaccepted-acceptances table. Item
     * columns live on whichever table the checkoutable morphs to, so
     * each candidate table is LEFT JOINed on (checkoutable_id,
     * checkoutable_type) and the per-type values are COALESCEd. A row
     * matches one item table at most, so the joins don't multiply rows.
     */
    public function orderByTableColumn(?string $sort, string $order): self
    {
        $order = $order === 'asc' ? 'asc' : 'desc';

        if ($sort === 'days_pending') {
            return $this->orderBy('checkout_acceptances.created_at', $order === 'asc' ? 'desc' : 'asc');
        }

        if ($sort === 'deleted_at') {
            return $this->orderBy('checkout_acceptances.deleted_at', $order);
        }

        if ($sort === 'target.name') {
            $nameExpr = Setting::getSettings()?->name_display_format === 'last_first'
                ? "COALESCE(NULLIF(sort_target.display_name, ''), CONCAT(sort_target.last_name, ' ', sort_target.first_name))"
                : "COALESCE(NULLIF(sort_target.display_name, ''), CONCAT(sort_target.first_name, ' ', sort_target.last_name))";

            return $this
                ->leftJoin('users as sort_target', 'checkout_acceptances.assigned_to_id', '=', 'sort_target.id')
                ->select('checkout_acceptances.*')
                ->orderByRaw($nameExpr.' '.$order);
        }

        $sortExprs = [
            'item.name' => "COALESCE(NULLIF(sort_asset.name, ''), sort_asset.asset_tag, sort_accessory.name, sort_component.name, sort_consumable.name, sort_license.name)",
            'asset_tag' => 'sort_asset.asset_tag',
            'model.name' => "COALESCE(sort_model.name, NULLIF(sort_accessory.model_number, ''), NULLIF(sort_component.model_number, ''), NULLIF(sort_consumable.model_number, ''))",
            'company.name' => 'sort_company.name',
            'category.name' => 'sort_category.name',
        ];

        if (! isset($sortExprs[$sort])) {
            return $this->orderBy('checkout_acceptances.created_at', $order);
        }

        $itemTables = [
            'sort_asset' => [Asset::class, 'assets'],
            'sort_accessory' => [Accessory::class, 'accessories'],
            'sort_component' => [Component::class, 'components'],
            'sort_consumable' => [Consumable::class, 'consumables'],
            'sort_license_seat' => [LicenseSeat::class, 'license_seats'],
        ];

        foreach ($itemTables as $alias => [$type, $table]) {
            $this->leftJoin($table.' as '.$alias, function ($join) use ($alias, $type) {
                $join->on('checkout_acceptances.checkoutable_id', '=', $alias.'.id')
                    ->where('checkout_acceptances.checkoutable_type', '=', $type);
            });
        }

        return $this
            ->leftJoin('licenses as sort_license', 'sort_license_seat.license_id', '=', 'sort_license.id')
            ->leftJoin('models as sort_model', 'sort_asset.model_id', '=', 'sort_model.id')
            ->leftJoin('companies as sort_company', 'sort_company.id', '=', DB::raw('COALESCE(sort_asset.company_id, sort_accessory.company_id, sort_component.company_id, sort_consumable.company_id, sort_license.company_id)'))
            ->leftJoin('categories as sort_category', 'sort_category.id', '=', DB::raw('COALESCE(sort_model.category_id, sort_accessory.category_id, sort_component.category_id, sort_consumable.category_id, sort_license.category_id)'))
            ->select('checkout_acceptances.*')
            ->orderByRaw($sortExprs[$sort].' '.$order);
    }
}
