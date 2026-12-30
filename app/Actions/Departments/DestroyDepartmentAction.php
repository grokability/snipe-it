<?php

namespace App\Actions\Departments;

use App\Exceptions\ItemStillHasUsers;
use App\Models\CompanyableScope;
use App\Models\Department;
use Illuminate\Support\Facades\DB;

class DestroyDepartmentAction
{
    /**
     * @throws ItemStillHasUsers
     */
    public static function run(Department $department): bool
    {
        return DB::transaction(function () use ($department): bool {
            $locked = Department::withoutGlobalScope(CompanyableScope::class)
                ->whereKey($department->getKey())
                ->lockForUpdate()
                ->first();
            if (! $locked || $locked->trashed()) {
                return false;
            }

            $locked->loadCount(['users as users_count' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class)]);

            if ($locked->users_count > 0) {
                throw new ItemStillHasUsers($locked);
            }

            if ($locked->delete() !== true) {
                throw new \RuntimeException('Failed to delete department '.$locked->id);
            }

            return true;
        });
    }
}
