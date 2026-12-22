<?php

namespace App\Actions\Departments;

use App\Exceptions\ItemStillHasUsers;
use App\Models\CompanyableScope;
use App\Models\Department;

class DestroyDepartmentAction
{
    /**
     * @throws ItemStillHasUsers
     */
    public static function run(Department $department): bool
    {
        // Departments can be shared across tenants (floater or
        // cross-company references), so the still-in-use count must
        // walk every tenant's users.
        $department->loadCount(['users as users_count' => fn($q) => $q->withoutGlobalScope(CompanyableScope::class)]);

        if ($department->users_count > 0) {
            throw new ItemStillHasUsers($department);
        }

        // Image file cleanup lives on the model's forceDeleted hook so
        // soft-delete + restore preserves the image reference.
        $department->delete();

        return true;
    }
}
