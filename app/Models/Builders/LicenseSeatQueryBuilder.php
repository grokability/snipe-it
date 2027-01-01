<?php

namespace App\Models\Builders;

use App\Models\LicenseSeat;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * @template TModel of LicenseSeat
 *
 * @extends Builder<TModel>
 */
class LicenseSeatQueryBuilder extends Builder
{
    public function orderByAssignedUser(string $order): self
    {
        $fullName = Setting::getSettings()?->name_display_format === 'last_first'
            ? "CONCAT_WS(' ', last_name, first_name)"
            : "CONCAT_WS(' ', first_name, last_name)";
        $displayName = Gate::denies('view', User::class) ? "WHEN display_name <> '' THEN display_name" : '';

        $nameExpression = "
            CASE
                $displayName
                WHEN last_name NOT IN ('', '0') THEN $fullName
                WHEN first_name <> '' THEN first_name
            END
        ";

        return $this
            ->withExists(['user as has_assigned_user_name' => fn (Builder $query): Builder => $query->whereRaw("($nameExpression) IS NOT NULL")])
            ->withAggregate('user as assigned_user_name', DB::raw($nameExpression))
            ->orderByDesc('has_assigned_user_name')
            ->orderBy('assigned_user_name', $order);
    }

    public function orderDepartments(string $order): self
    {
        return $this
            ->leftJoin('users as license_seat_users', 'license_seats.assigned_to', '=', 'license_seat_users.id')
            ->leftJoin('departments as license_user_dept', 'license_user_dept.id', '=', 'license_seat_users.department_id')
            ->whereNotNull('license_seats.assigned_to')
            ->orderBy('license_user_dept.name', $order);
    }

    public function orderCompany(string $order): self
    {
        return $this
            ->leftJoin('users as license_seat_users', 'license_seats.assigned_to', '=', 'license_seat_users.id')
            ->leftJoin('companies as license_user_company', 'license_user_company.id', '=', 'license_seat_users.company_id')
            ->whereNotNull('license_seats.assigned_to')
            ->orderBy('license_user_company.name', $order);
    }

    public function byAssigned(): self
    {
        return $this->where(function ($query) {
            $query->whereNotNull('assigned_to')
                ->orWhereNotNull('asset_id');
        });
    }
}
