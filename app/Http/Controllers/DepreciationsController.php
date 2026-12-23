<?php

namespace App\Http\Controllers;

use App\Actions\Depreciations\DestroyDepreciationAction;
use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasLicenses;
use App\Models\Depreciation;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * This controller handles all actions related to Depreciations for
 * the Snipe-IT Asset Management application.
 *
 * @version    v1.0
 */
class DepreciationsController extends Controller
{
    /**
     * Returns a view that invokes the ajax tables which actually contains
     * the content for the depreciation listing, which is generated in getDatatable.
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @see DepreciationsController::getDatatable() method that generates the JSON response
     * @since [v1.0]
     */
    public function index(): View
    {
        $this->authorize('view', Depreciation::class);

        return view('depreciations/index');
    }

    /**
     * Returns a view that displays a form to create a new depreciation.
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @see DepreciationsController::postCreate()
     * @since [v1.0]
     */
    public function create(): View
    {
        $this->authorize('create', Depreciation::class);

        // Show the page
        return view('depreciations/edit')->with('item', new Depreciation)->with('depreciation_method', Setting::getSettings()->depreciation_method);
    }

    /**
     * Validates and stores the new depreciation data.
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @see DepreciationsController::postCreate()
     * @since [v1.0]
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Depreciation::class);

        // create a new instance
        $depreciation = new Depreciation;
        // Depreciation data
        $depreciation->name = $request->input('name');
        $depreciation->months = $request->input('months');
        $depreciation->created_by = auth()->id();
        $isDiminishing = $depreciation->depreciation_method === 'diminish';

        $request->validate([
            'depreciation_min' => [
                Rule::requiredIf($isDiminishing),
                'numeric',
                'nullable',
                function ($attribute, $value, $fail) use ($request): void {
                    if ($request->input('depreciation_type') == 'percent' && ($value < 0 || $value > 100)) {
                        $fail(trans('validation.percent'));
                    }
                },
            ],
            'depreciation_type' => Rule::requiredIf($isDiminishing),
            'nullable|in:amount,percent',
            'rate_multiplier' => [
                Rule::requiredIf($isDiminishing),
                'nullable',
                'numeric',
            ],
            'fiscal_year_start_month' => [
                Rule::requiredIf($isDiminishing),
                'nullable',
                'numeric',
            ],
        ]);
        $depreciation->depreciation_type = $request->input('depreciation_type');
        $depreciation->depreciation_min = $request->input('depreciation_min');
        $depreciation->rate_multiplier = $request->input('rate_multiplier');
        $depreciation->fiscal_year_start_month = $request->input('fiscal_year_start_month');

        // Was the asset created?
        if ($depreciation->save()) {
            // Redirect to the new depreciation  page
            return redirect()->route('depreciations.index')->with('success', trans('admin/depreciations/message.create.success'));
        }

        return redirect()->back()->withInput()->withErrors($depreciation->getErrors());
    }

    /**
     * Returns a view that displays a form to update a depreciation.
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @see DepreciationsController::postEdit()
     * @since [v1.0]
     */
    public function edit(Depreciation $depreciation): RedirectResponse|View
    {

        $this->authorize('update', $depreciation);

        return view('depreciations/edit')->with('item', $depreciation)->with('depreciation_method', Setting::getSettings()->depreciation_method);
    }

    /**
     * Validates and stores the updated depreciation data.
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @see DepreciationsController::getEdit()
     * @since [v1.0]
     */
    public function update(Request $request, Depreciation $depreciation): RedirectResponse
    {

        $this->authorize('update', $depreciation);
        $depreciation->name = $request->input('name');
        $depreciation->months = $request->input('months');
        $isDiminishing = $depreciation->depreciation_method === 'diminish';

        $request->validate([
            'depreciation_min' => [
                Rule::requiredIf($isDiminishing),
                'numeric',
                'nullable',
                function ($attribute, $value, $fail) use ($request): void {
                    if ($request->input('depreciation_type') == 'percent' && ($value < 0 || $value > 100)) {
                        $fail(trans('validation.percent'));
                    }
                },
            ],
            'depreciation_type' => Rule::requiredIf($isDiminishing),
            'nullable|in:amount,percent',
            'rate_multiplier' => [
                Rule::requiredIf($isDiminishing),
                'nullable',
                'numeric',
            ],
            'fiscal_year_start_month' => [
                Rule::requiredIf($isDiminishing),
                'nullable',
                'numeric',
            ],
        ]);
        $depreciation->depreciation_type = $request->input('depreciation_type');
        $depreciation->depreciation_min = $request->input('depreciation_min');
        $depreciation->rate_multiplier = $request->input('rate_multiplier');
        $depreciation->fiscal_year_start_month = $request->input('fiscal_year_start_month');

        // Was the asset created?
        if ($depreciation->save()) {
            // Redirect to the depreciation page
            return redirect()->route('depreciations.index')->with('success', trans('admin/depreciations/message.update.success'));
        }

        return redirect()->back()->withInput()->withErrors($depreciation->getErrors());
    }

    /**
     * Validates and deletes a selected depreciation.
     *
     * This is a hard-delete. We do not currently soft-delete depreciations.
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @since [v1.0]
     *
     * @param  int  $depreciationId
     */
    public function destroy($depreciationId): RedirectResponse
    {
        if (is_null($depreciation = Depreciation::find($depreciationId))) {
            return redirect()->route('depreciations.index')->with('error', trans('admin/depreciations/message.not_found'));
        }

        $this->authorize('delete', $depreciation);

        try {
            DestroyDepreciationAction::run($depreciation);
        } catch (ItemStillHasAssets|ItemStillHasAssetModels|ItemStillHasLicenses $e) {
            return redirect()->route('depreciations.index')->with('error', trans('admin/depreciations/message.assoc_users'));
        }

        return redirect()->route('depreciations.index')->with('success', trans('admin/depreciations/message.delete.success'));
    }

    /**
     * Returns a view that displays a form to display depreciation listing
     *
     * @author [A. Gianotto] [<snipe@snipe.net]
     *
     * @see DepreciationsController::postEdit()
     * @since [v1.0]
     */
    public function show(Depreciation $depreciation): View|RedirectResponse
    {
        $depreciation = Depreciation::withCount('assets as assets_count')
            ->withCount('models as models_count')
            ->withCount('licenses as licenses_count')
            ->find($depreciation->id);

        $this->authorize('view', $depreciation);

        if ($depreciation) {
            return view('depreciations/view', compact('depreciation'));

        }

        return redirect()->route('depreciations.index')->with('error', trans('admin/depreciations/message.does_not_exist'));

    }
}
