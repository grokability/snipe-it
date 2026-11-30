<?php

namespace App\Http\Controllers;

use App\Enums\StatusLabelType;
use App\Helpers\Helper;
use App\Models\CompanyableScope;
use App\Models\Statuslabel;
use App\Rules\CssColor;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * This controller handles all actions related to Status Labels for
 * the Snipe-IT Asset Management application.
 *
 * @version    v1.0
 */
class StatuslabelsController extends Controller
{
    /**
     * Show a list of all the statuslabels.
     */
    public function index(): View
    {
        $this->authorize('view', Statuslabel::class);

        return view('statuslabels.index');
    }

    public function show(Statuslabel $statuslabel): View|RedirectResponse
    {
        $this->authorize('view', Statuslabel::class);

        return view('statuslabels.view')->with('statuslabel', $statuslabel);
    }

    /**
     * Statuslabel create.
     */
    public function create(): View
    {
        // Show the page
        $this->authorize('create', Statuslabel::class);

        return view('statuslabels/edit')
            ->with('item', new Statuslabel)
            ->with('statuslabel_types', Helper::statusTypeList());
    }

    /**
     * Statuslabel create form processing.
     */
    public function store(Request $request): RedirectResponse
    {
        $this->authorize('create', Statuslabel::class);
        // create a new model instance
        $statusLabel = new Statuslabel;

        $request->validate([
            'statuslabel_types' => ['required', 'string', Rule::enum(StatusLabelType::class)],
            'color' => ['nullable', new CssColor],
        ]);

        $statusType = Statuslabel::getStatuslabelTypesForDB($request->input('statuslabel_types'));

        // Save the Statuslabel data
        $statusLabel->name = $request->input('name');
        $statusLabel->created_by = auth()->id();
        $statusLabel->notes = $request->input('notes');
        $statusLabel->deployable = $statusType['deployable'];
        $statusLabel->pending = $statusType['pending'];
        $statusLabel->archived = $statusType['archived'];
        $statusLabel->color = $request->input('color');
        $statusLabel->show_in_nav = $request->input('show_in_nav', 0);
        $statusLabel->default_label = $request->input('default_label', 0);

        if ($statusLabel->save()) {
            // Redirect to the new Statuslabel  page
            return redirect()->route('statuslabels.index')->with('success', trans('admin/statuslabels/message.create.success'));
        }

        return redirect()->back()->withInput()->withErrors($statusLabel->getErrors());
    }

    /**
     * Statuslabel update.
     */
    public function edit(Statuslabel $statuslabel): View|RedirectResponse
    {
        $this->authorize('update', Statuslabel::class);

        $statuslabel_types = Helper::statusTypeList();

        return view('statuslabels/edit', compact('statuslabel_types'))
            ->with('item', $statuslabel)
            ->with('use_statuslabel_type', $statuslabel);
    }

    /**
     * Statuslabel update form processing page.
     */
    public function update(Request $request, Statuslabel $statuslabel): RedirectResponse
    {
        $this->authorize('update', Statuslabel::class);

        $request->validate([
            'statuslabel_types' => ['required', 'string', Rule::enum(StatusLabelType::class)],
            'color' => ['nullable', new CssColor],
        ]);

        // Update the Statuslabel data
        $statustype = Statuslabel::getStatuslabelTypesForDB($request->input('statuslabel_types'));
        $statuslabel->name = $request->input('name');
        $statuslabel->notes = $request->input('notes');
        $statuslabel->deployable = $statustype['deployable'];
        $statuslabel->pending = $statustype['pending'];
        $statuslabel->archived = $statustype['archived'];
        $statuslabel->color = $request->input('color');
        $statuslabel->show_in_nav = $request->input('show_in_nav', 0);
        $statuslabel->default_label = $request->input('default_label', 0);

        // Was the asset created?
        if ($statuslabel->save()) {
            // Redirect to the saved Statuslabel page
            return redirect()->route('statuslabels.index')->with('success', trans('admin/statuslabels/message.update.success'));
        }

        return redirect()->back()->withInput()->withErrors($statuslabel->getErrors());
    }

    /**
     * Delete the given Statuslabel.
     *
     * @param  int  $statuslabelId
     */
    public function destroy($statuslabelId): RedirectResponse
    {
        $this->authorize('delete', Statuslabel::class);
        // Check if the Statuslabel exists
        if (is_null($statuslabel = Statuslabel::find($statuslabelId))) {
            return redirect()->route('statuslabels.index')->with('error', trans('admin/statuslabels/message.not_found'));
        }

        // Check that there are no assets associated across any company under FMCS
        if ($statuslabel->assets()->withoutGlobalScope(CompanyableScope::class)->count() == 0) {
            $statuslabel->delete();

            return redirect()->route('statuslabels.index')->with('success', trans('admin/statuslabels/message.delete.success'));
        }

        return redirect()->route('statuslabels.index')->with('error', trans('admin/statuslabels/message.assoc_assets'));
    }
}
