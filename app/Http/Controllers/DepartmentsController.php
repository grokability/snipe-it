<?php

namespace App\Http\Controllers;

use App\Actions\Departments\DestroyDepartmentAction;
use App\Exceptions\ItemStillHasUsers;
use App\Http\Requests\ImageUploadRequest;
use App\Models\Company;
use App\Models\Department;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class DepartmentsController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    /**
     * Returns a view that invokes the ajax tables which actually contains
     * the content for the assets listing, which is generated in getDatatable.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @see AssetController::getDatatable() method that generates the JSON response
     * @since [v4.0]
     */
    public function index(Request $request): View
    {
        $this->authorize('index', Department::class);
        $company = null;
        if ($request->filled('company_id')) {
            $company = Company::find($request->input('company_id'));
        }

        return view('departments/index')->with('company', $company);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function store(ImageUploadRequest $request): RedirectResponse
    {
        $this->authorize('create', Department::class);
        $department = new Department;
        $department->fill($request->all());
        $department->created_by = auth()->id();
        $department->manager_id = ($request->filled('manager_id') ? $request->input('manager_id') : null);
        $department->location_id = ($request->filled('location_id') ? $request->input('location_id') : null);
        // `exists()` not `filled()`: an explicit `company_id: null` on
        // input must route through `getIdForCurrentUser` (which coerces
        // to the actor's own company for non-superusers) rather than
        // write null directly and detach the record from tenant scope.
        $department->company_id = $request->exists('company_id')
            ? Company::getIdForCurrentUser($request->input('company_id'))
            : null;
        $department->tag_color = $request->input('tag_color');
        $department->notes = $request->input('notes');
        $department = $request->handleImages($department);

        if ($department->save()) {
            return redirect()->route('departments.index')->with('success', trans('admin/departments/message.create.success'));
        }

        return redirect()->back()->withInput()->withErrors($department->getErrors());
    }

    /**
     * Returns a view that invokes the ajax tables which actually contains
     * the content for the department detail page.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function show(Department $department): View|RedirectResponse
    {
        $this->authorize('view', $department);

        return view('departments/view', compact('department'));
    }

    /**
     * Returns a form view used to create a new department.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @see DepartmentsController::postCreate() method that validates and stores the data
     * @since [v4.0]
     */
    public function create(): View
    {
        $this->authorize('create', Department::class);

        return view('departments/edit')->with('item', new Department);
    }

    /**
     * Validates and deletes selected department.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function destroy(Department $department): RedirectResponse
    {
        $this->authorize('delete', $department);

        try {
            DestroyDepartmentAction::run($department);
        } catch (ItemStillHasUsers $e) {
            return redirect()->to(route('departments.index'))->with('error', trans('admin/departments/message.assoc_users'));
        }

        return redirect()->back()->with('success', trans('admin/departments/message.delete.success'));
    }

    /**
     * Makes a form view to edit Department information.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @see LocationsController::postCreate() method that validates and stores
     * @since [v1.0]
     */
    public function edit(Department $department): View|RedirectResponse
    {
        $this->authorize('update', $department);

        return view('departments/edit')->with('item', $department);
    }

    /**
     * Save updated Department information.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @see LocationsController::postCreate() method that validates and stores
     * @since [v1.0]
     */
    public function update(ImageUploadRequest $request, Department $department): RedirectResponse
    {

        $this->authorize('update', $department);

        $department->fill($request->all());
        $department->manager_id = ($request->filled('manager_id') ? $request->input('manager_id') : null);
        $department->location_id = ($request->filled('location_id') ? $request->input('location_id') : null);
        // `exists()` not `filled()`: an explicit `company_id: null` on
        // input must route through `getIdForCurrentUser` (which coerces
        // to the actor's own company for non-superusers) rather than
        // write null directly and detach the record from tenant scope.
        $department->company_id = $request->exists('company_id')
            ? Company::getIdForCurrentUser($request->input('company_id'))
            : null;
        $department->phone = $request->input('phone');
        $department->fax = $request->input('fax');
        $department->tag_color = $request->input('tag_color');
        $department->notes = $request->input('notes');
        $department = $request->handleImages($department);

        if ($department->save()) {
            return redirect()->route('departments.index')->with('success', trans('admin/departments/message.update.success'));
        }

        return redirect()->back()->withInput()->withErrors($department->getErrors());
    }
}
