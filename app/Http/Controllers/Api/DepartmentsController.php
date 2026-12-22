<?php

namespace App\Http\Controllers\Api;

use App\Actions\Departments\DestroyDepartmentAction;
use App\Enums\FileStorage;
use App\Exceptions\ItemStillHasUsers;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterRequest;
use App\Http\Requests\ImageUploadRequest;
use App\Http\Requests\StoreDepartmentRequest;
use App\Http\Transformers\DepartmentsTransformer;
use App\Http\Transformers\SelectlistTransformer;
use App\Models\Company;
use App\Models\CompanyableScope;
use App\Models\Department;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DepartmentsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @author [Godfrey Martinez] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function index(FilterRequest $request): JsonResponse|array
    {
        $this->authorize('view', Department::class);
        $allowed_columns = ['id', 'name', 'image', 'users_count', 'notes', 'tag_color', 'created_at'];

        $departments = Department::select(
            [
                'departments.id',
                'departments.name',
                'departments.phone',
                'departments.fax',
                'departments.location_id',
                'departments.company_id',
                'departments.manager_id',
                'departments.created_at',
                'departments.updated_at',
                'departments.image',
                'departments.tag_color',
                'departments.notes',
            ])->with('location')->with('manager')->with('company')
            ->withCount('users as users_count')
                // Preload scope-stripped exists flag for Department::isDeletable
                // so the datatable disabled-state matches the destroy Action's
                // cross-tenant count. Separate from the visible users_count
                // which stays tenant-scoped.
            ->withExists([
                'users as has_any_users' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class),
            ]);

        // This invokes the Searchable model trait scopeTextSearch and will handle input by search or by advanced search filter
        if ($request->filled('filter') || $request->filled('search')) {
            $departments->TextSearch($request->input('filter') ? $request->input('filter') : $request->input('search'));
        }

        if ($request->filled('name')) {
            $departments->where('departments.name', '=', $request->input('name'));
        }

        if ($request->filled('company_id')) {
            $departments->where('departments.company_id', '=', $request->input('company_id'));
        }

        if ($request->filled('manager_id')) {
            $departments->where('departments.manager_id', '=', $request->input('manager_id'));
        }

        if ($request->filled('location_id')) {
            $departments->where('departments.location_id', '=', $request->input('location_id'));
        }

        if ($request->filled('tag_color')) {
            $departments->where('departments.tag_color', '=', $request->input('tag_color'));
        }

        $total = $departments->count();

        // Make sure the offset and limit are actually integers and do not exceed system limits
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');

        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $sort = in_array($request->input('sort'), $allowed_columns) ? $request->input('sort') : 'created_at';

        switch ($request->input('sort')) {
            case 'location':
                $departments->OrderLocation($order);
                break;
            case 'manager':
                $departments->OrderManager($order);
                break;
            case 'company':
                $departments->OrderCompany($order);
                break;
            case 'created_by':
                $departments->OrderByCreatedBy($order);
                break;
            default:
                $departments->orderBy($sort, $order);
                break;
        }
        $departments = $departments->skip($offset)->take($limit)->get();

        return (new DepartmentsTransformer)->transformDepartments($departments, $total);

    }

    /**
     * Store a newly created resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     *
     * @param  ImageUploadRequest  $request
     */
    public function store(StoreDepartmentRequest $request): JsonResponse
    {
        $department = new Department;
        $department->fill($request->validated());
        $department->company_id = Company::getIdForCurrentUser($request->input('company_id'));
        $department = $request->handleImages($department);

        $department->created_by = auth()->id();
        $department->manager_id = ($request->filled('manager_id') ? $request->input('manager_id') : null);

        if ($department->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', (new DepartmentsTransformer)->transformDepartment($department), trans('admin/departments/message.create.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $department->getErrors()));

    }

    /**
     * Display the specified resource.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     *
     * @param  int  $id
     */
    public function show($id): array
    {
        $this->authorize('view', Department::class);
        $department = Department::withCount('users as users_count')->findOrFail($id);

        return (new DepartmentsTransformer)->transformDepartment($department);
    }

    /**
     * Update the specified resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v5.0]
     *
     * @param  int  $id
     */
    public function update(ImageUploadRequest $request, $id): JsonResponse
    {
        $this->authorize('update', Department::class);
        $department = Department::findOrFail($id);
        $department->fill($request->all());
        if ($request->has('company_id')) {
            $department->company_id = Company::getIdForCurrentUser($request->input('company_id'));
        }
        $department = $request->handleImages($department);

        if ($department->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', (new DepartmentsTransformer)->transformDepartment($department), trans('admin/departments/message.update.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $department->getErrors()));
    }

    /**
     * Validates and deletes selected department.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function destroy($id): JsonResponse
    {
        $department = Department::findOrFail($id);

        $this->authorize('delete', $department);

        try {
            DestroyDepartmentAction::run($department);
        } catch (ItemStillHasUsers $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/departments/message.assoc_users')));
        }

        return response()->json(Helper::formatStandardApiResponse('success', null, trans('admin/departments/message.delete.success')));
    }

    /**
     * Gets a paginated collection for the select2 menus
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0.16]
     * @see SelectlistTransformer
     */
    public function selectlist(Request $request): array
    {

        $this->authorize('view.selectlists');
        $departments = Department::select([
            'id',
            'name',
            'image',
            'tag_color',
        ]);

        if ($request->filled('search')) {
            $departments = $departments->where('name', 'LIKE', '%'.$request->input('search').'%');
        }

        $departments = Helper::paginateBuilderOrAll($departments->orderBy('name', 'ASC'));

        // Loop through and set some custom properties for the transformer to use.
        // This lets us have more flexibility in special cases like assets, where
        // they may not have a ->name value but we want to display something anyway
        foreach ($departments as $department) {
            $department->use_image = ($department->image) ? Storage::disk('public')->url(FileStorage::Departments->publicPath().$department->image, $department->image) : null;
        }

        return (new SelectlistTransformer)->transformSelectlist($departments);
    }
}
