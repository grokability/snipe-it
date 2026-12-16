<?php

namespace App\Http\Controllers\Api;

use App\Actions\StatusLabels\DestroyStatuslabelAction;
use App\Enums\StatusLabelType;
use App\Exceptions\ItemStillHasAssets;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterRequest;
use App\Http\Transformers\AssetsTransformer;
use App\Http\Transformers\PieChartTransformer;
use App\Http\Transformers\SelectlistTransformer;
use App\Http\Transformers\StatuslabelsTransformer;
use App\Models\Asset;
use App\Models\CompanyableScope;
use App\Models\Setting;
use App\Models\Statuslabel;
use App\Rules\CssColor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

class StatuslabelsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function index(FilterRequest $request): array
    {
        $this->authorize('view', Statuslabel::class);
        $allowed_columns = [
            'id',
            'name',
            'created_at',
            'assets_count',
            'color',
            'notes',
            'default_label',
            'show_in_nav',
        ];

        $statuslabels = Statuslabel::with('adminuser')
            ->withCount('assets as assets_count')
            // Preload scope-stripped exists flag for Statuslabel::isDeletable
            // so the datatable disabled-state matches the destroy Action's
            // cross-tenant count. Separate from the visible assets_count
            // which stays tenant-scoped.
            ->withExists([
                'assets as has_any_assets' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class),
            ]);

        // This invokes the Searchable model trait scopeTextSearch and will handle input by search or by advanced search filter
        if ($request->filled('filter') || $request->filled('search')) {
            $statuslabels->TextSearch($request->input('filter') ? $request->input('filter') : $request->input('search'));
        }

        if ($request->filled('name')) {
            $statuslabels->where('name', '=', $request->input('name'));
        }

        // Filter by the semantic status_type (StatusLabelType enum
        // value). Unknown values fall through to the full list rather
        // than erroring, matching pre-enum behavior.
        if ($request->filled('status_type')) {
            match (StatusLabelType::tryFrom(strtolower((string) $request->input('status_type')))) {
                StatusLabelType::Pending => $statuslabels->Pending(),
                StatusLabelType::Archived => $statuslabels->Archived(),
                StatusLabelType::Deployable => $statuslabels->Deployable(),
                StatusLabelType::Undeployable => $statuslabels->Undeployable(),
                default => null,
            };
        }

        // Make sure the offset and limit are actually integers and do not exceed system limits
        $total = $statuslabels->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');
        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $sort_override = $request->input('sort');
        $column_sort = in_array($sort_override, $allowed_columns) ? $sort_override : 'created_at';

        switch ($sort_override) {
            case 'created_by':
                $statuslabels = $statuslabels->OrderByCreatedBy($order);
                break;
            default:
                $statuslabels = $statuslabels->orderBy($column_sort, $order);
                break;
        }

        $statuslabels = $statuslabels->skip($offset)->take($limit)->get();

        return (new StatuslabelsTransformer)->transformStatuslabels($statuslabels, $total);
    }

    /**
     * Store a newly created resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorize('create', Statuslabel::class);
        $request->except('deployable', 'pending', 'archived');

        $request->validate([
            'type' => ['required', 'string', Rule::enum(StatusLabelType::class)],
            'color' => ['nullable', new CssColor],
        ]);

        $statuslabel = new Statuslabel;
        $statuslabel->fill($request->all());

        $statusType = Statuslabel::getStatuslabelTypesForDB($request->input('type'));
        $statuslabel->deployable = $statusType['deployable'];
        $statuslabel->pending = $statusType['pending'];
        $statuslabel->archived = $statusType['archived'];
        // Coerce boolean-shaped columns through $request->boolean()
        // so a malformed payload (nested object / array) can't slam
        // an object into a tinyint column and blow up at save() with
        // a 500. Non-scalar payloads land as false, which the caller
        // can correct on retry with a proper boolean value.
        $statuslabel->color = is_scalar($request->input('color')) ? $request->input('color') : null;
        $statuslabel->show_in_nav = $request->boolean('show_in_nav');
        $statuslabel->default_label = $request->boolean('default_label');

        if ($statuslabel->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', $statuslabel, trans('admin/statuslabels/message.create.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $statuslabel->getErrors()));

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
        $this->authorize('view', Statuslabel::class);
        // Match index()'s eager load so isDeletable() (via available_actions.delete
        // and bulk_selectable.delete) reads the preloaded count instead of firing
        // a fallback assets()->count() query.
        $statuslabel = Statuslabel::withCount('assets as assets_count')->findOrFail($id);

        return (new StatuslabelsTransformer)->transformStatuslabel($statuslabel);
    }

    /**
     * Update the specified resource in storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     *
     * @param  int  $id
     */
    public function update(Request $request, $id): JsonResponse
    {
        $this->authorize('update', Statuslabel::class);
        $statuslabel = Statuslabel::findOrFail($id);

        $request->except('deployable', 'pending', 'archived');

        $request->validate([
            'type' => ['required', 'string', Rule::enum(StatusLabelType::class)],
            'color' => ['nullable', new CssColor],
        ]);

        $statuslabel->fill($request->all());

        $statusType = Statuslabel::getStatuslabelTypesForDB($request->input('type'));
        $statuslabel->deployable = $statusType['deployable'];
        $statuslabel->pending = $statusType['pending'];
        $statuslabel->archived = $statusType['archived'];
        // Coerce boolean-shaped columns through $request->boolean()
        // so a malformed payload (nested object / array) can't slam
        // an object into a tinyint column and blow up at save() with
        // a 500. Non-scalar payloads land as false, which the caller
        // can correct on retry with a proper boolean value.
        $statuslabel->color = is_scalar($request->input('color')) ? $request->input('color') : null;
        $statuslabel->show_in_nav = $request->boolean('show_in_nav');
        $statuslabel->default_label = $request->boolean('default_label');

        if ($statuslabel->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', $statuslabel, trans('admin/statuslabels/message.update.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $statuslabel->getErrors()));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     *
     * @param  int  $id
     */
    public function destroy($id): JsonResponse
    {
        $this->authorize('delete', Statuslabel::class);
        $statuslabel = Statuslabel::findOrFail($id);
        $this->authorize('delete', $statuslabel);

        try {
            DestroyStatuslabelAction::run($statuslabel);
        } catch (ItemStillHasAssets $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/statuslabels/message.assoc_assets')));
        }

        return response()->json(Helper::formatStandardApiResponse('success', null, trans('admin/statuslabels/message.delete.success')));
    }

    /**
     * Show a count of assets by status label for pie chart
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v3.0]
     */
    public function getAssetCountByStatuslabel(): array
    {

        abort_unless(Gate::allows('view', Statuslabel::class) || Gate::allows('view', Asset::class), 403);

        if (Setting::getSettings()->show_archived_in_list == 0) {
            $statuslabels = Statuslabel::withCount('assets')->where('archived', '0')->get();
        } else {
            $statuslabels = Statuslabel::withCount('assets')->get();
        }

        $total = [];

        foreach ($statuslabels as $statuslabel) {

            $total[$statuslabel->name]['label'] = $statuslabel->name;
            $total[$statuslabel->name]['count'] = $statuslabel->assets_count;

            if ($statuslabel->color != '') {
                $total[$statuslabel->name]['color'] = $statuslabel->color;
            }
        }

        return (new PieChartTransformer)->transformPieChartDate($total);

    }

    /**
     * Show a count of assets by meta status type for pie chart
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v6.0.11]
     */
    public function getAssetCountByMetaStatus(): array
    {
        // Dashboard pie-chart data: asset counts bucketed by meta
        // status type (RTD / deployed / archived / pending /
        // undeployable). Same widening rationale as
        // getAssetCountByStatuslabel() above.
        abort_unless(Gate::allows('view', Statuslabel::class) || Gate::allows('view', Asset::class), 403);

        $total['rtd']['label'] = trans('general.ready_to_deploy');
        $total['rtd']['count'] = Asset::RTD()->count();

        $total['deployed']['label'] = trans('general.deployed');
        $total['deployed']['count'] = Asset::Deployed()->count();

        $total['archived']['label'] = trans('general.archived');
        $total['archived']['count'] = Asset::Archived()->count();

        $total['pending']['label'] = trans('general.pending');
        $total['pending']['count'] = Asset::Pending()->count();

        $total['undeployable']['label'] = trans('general.undeployable');
        $total['undeployable']['count'] = Asset::Undeployable()->count();

        return (new PieChartTransformer)->transformPieChartDate($total);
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
    public function assets(Request $request, $id): array
    {
        $this->authorize('view', Statuslabel::class);
        $this->authorize('index', Asset::class);
        $assets = Asset::where('status_id', '=', $id)->with('assignedTo');

        $allowed_columns = [
            'id',
            'name',
        ];

        $offset = request('offset', 0);
        $limit = $request->input('limit', 50);
        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $sort = in_array($request->input('sort'), $allowed_columns) ? $request->input('sort') : 'created_at';
        $assets->orderBy($sort, $order);

        $total = $assets->count();
        $assets = $assets->skip($offset)->take($limit)->get();

        return (new AssetsTransformer)->transformAssets($assets, $total);
    }

    /**
     * Returns a boolean response based on whether the status label
     * is one that is deployable or pending.
     *
     * This is used by the hardware create/edit view to determine whether
     * we should provide a dropdown of users for them to check the asset out to,
     * and whether we show a warning that the asset will be checked in if it's already
     * assigned but the status is changed to one that isn't pending or deployable
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function checkIfDeployable($id): string
    {
        $this->authorize('view', Statuslabel::class);
        $statuslabel = Statuslabel::findOrFail($id);
        if (($statuslabel->getStatuslabelType() == 'pending') || ($statuslabel->getStatuslabelType() == 'deployable')) {
            return '1';
        }

        return '0';
    }

    /**
     * Gets a paginated collection for the select2 menus
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v6.1.1]
     * @see SelectlistTransformer
     */
    public function selectlist(Request $request): array
    {

        $this->authorize('view.selectlists');
        $statuslabels = Statuslabel::orderBy('default_label', 'desc')->orderBy('name', 'asc')->orderBy('deployable', 'desc');

        if ($request->filled('search')) {
            $statuslabels = $statuslabels->where('name', 'LIKE', '%'.$request->input('search').'%');
        }

        if ($request->filled('deployable')) {
            $statuslabels = $statuslabels->where('deployable', '=', '1');
        }

        if ($request->filled('pending')) {
            $statuslabels = $statuslabels->where('pending', '=', '1');
        }

        if ($request->filled('archived')) {
            $statuslabels = $statuslabels->where('archived', '=', '1');
        }

        $statuslabels = Helper::paginateBuilderOrAll($statuslabels->orderBy('name', 'ASC'));

        // Loop through and set some custom properties for the transformer to use.
        // This lets us have more flexibility in special cases like assets, where
        // they may not have a ->name value but we want to display something anyway
        foreach ($statuslabels as $statuslabel) {
            $statuslabel->use_text = $statuslabel->name;
        }

        return (new SelectlistTransformer)->transformSelectlist($statuslabels);
    }
}
