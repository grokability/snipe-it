<?php

namespace App\Http\Transformers;

use App\Enums\FileStorage;
use App\Helpers\Helper;
use App\Models\Department;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class DepartmentsTransformer
{
    public function transformDepartments(Collection $departments, $total)
    {
        $array = [];
        foreach ($departments as $department) {
            $array[] = self::transformDepartment($department);
        }

        return (new DatatablesTransformer)->transformDatatables($array, $total);
    }

    public function transformDepartment(?Department $department = null)
    {
        if ($department) {
            $array = [
                'id' => (int) $department->id,
                'name' => e($department->name),
                'phone' => ($department->phone != '') ? e($department->phone) : null,
                'fax' => ($department->fax != '') ? e($department->fax) : null,
                'image' => ($department->image) ? Storage::disk('public')->url(FileStorage::Departments->publicPath().e($department->image)) : null,
                'company' => ($department->company) ? [
                    'id' => (int) $department->company->id,
                    'name' => e($department->company->name),
                    'tag_color' => $department->company->tag_color ? e($department->company->tag_color) : null,
                ] : null,
                'manager' => ($department->manager) ? [
                    'id' => (int) $department->manager->id,
                    'name' => e($department->manager->display_name),
                    'first_name' => e($department->manager->first_name),
                    'last_name' => e($department->manager->last_name),
                ] : null,
                'location' => ($department->location) ? [
                    'id' => (int) $department->location->id,
                    'name' => e($department->location->name),
                    'tag_color' => $department->location->tag_color ? e($department->location->tag_color) : null,
                ] : null,
                'users_count' => (int) ($department->users_count),
                'tag_color' => $department->tag_color ? e($department->tag_color) : null,
                'notes' => Helper::parseEscapedMarkedownInline($department->notes),
                'created_at' => Helper::getFormattedDateObject($department->created_at, 'datetime'),
                'updated_at' => Helper::getFormattedDateObject($department->updated_at, 'datetime'),
            ];

            // Delete gate now goes through Department::isDeletable() which
            // does a scope-stripped exists check instead of the previous
            // tenant-scoped users_count == 0, so the datatable disabled-
            // state stays consistent with the destroy Action under FMCS.
            $permissions_array['available_actions'] = [
                'update' => Gate::allows('update', $department),
                'delete' => $department->isDeletable(),
                'bulk_selectable' => [
                    'delete' => $department->isDeletable(),
                ],
            ];

            $array += $permissions_array;

            return $array;
        }
    }
}
