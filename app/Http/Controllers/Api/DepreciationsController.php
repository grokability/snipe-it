<?php

namespace App\Http\Controllers\Api;

use App\Actions\Depreciations\DestroyDepreciationAction;
use App\Exceptions\ItemStillHasAssetModels;
use App\Exceptions\ItemStillHasAssets;
use App\Exceptions\ItemStillHasLicenses;
use App\Helpers\Helper;
use App\Http\Controllers\Controller;
use App\Http\Requests\FilterRequest;
use App\Http\Transformers\DepreciationsTransformer;
use App\Models\CompanyableScope;
use App\Models\Depreciation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DepreciationsController extends Controller
{
    /**
     * Display a listing of the resource.
     *
     * @author [A. Gianotto] [<snipe@snipe.net>]
     *
     * @since [v4.0]
     */
    public function index(FilterRequest $request): JsonResponse|array
    {
        $this->authorize('view', Depreciation::class);
        $allowed_columns = [
            'id',
            'name',
            'months',
            'depreciation_min',
            'depreciation_type',
            'created_at',
            'assets_count',
            'models_count',
            'licenses_count',
        ];

        $depreciations = Depreciation::select(['depreciations.id', 'depreciations.name', 'depreciations.months', 'depreciations.depreciation_min', 'depreciations.depreciation_type', 'depreciations.created_at', 'depreciations.updated_at', 'depreciations.created_by'])
            ->with('adminuser')
            ->withCount('assets as assets_count')
            ->withCount('models as models_count')
            ->withCount('licenses as licenses_count')
            // Preload scope-stripped exists flags for Depreciation::isDeletable
            // so the datatable disabled-state matches the destroy Action's
            // cross-tenant count. `models` is not Companyable so no
            // scope-strip is needed on that one.
            ->withExists([
                'assets as has_any_assets' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class),
                'licenses as has_any_licenses' => fn ($q) => $q->withoutGlobalScope(CompanyableScope::class),
                'models as has_any_models',
            ]);

        // This invokes the Searchable model trait scopeTextSearch and will handle input by search or by advanced search filter
        if ($request->filled('filter') || $request->filled('search')) {
            $depreciations->TextSearch($request->input('filter') ? $request->input('filter') : $request->input('search'));
        }

        // Make sure the offset and limit are actually integers and do not exceed system limits
        $total = $depreciations->count();
        $offset = ($request->input('offset') > $total) ? $total : app('api_offset_value');
        $limit = app('api_limit_value');
        $order = $request->input('order') === 'asc' ? 'asc' : 'desc';
        $sort_override = $request->input('sort');
        $column_sort = in_array($sort_override, $allowed_columns) ? $sort_override : 'created_at';

        switch ($sort_override) {
            case 'created_by':
                $depreciations = $depreciations->OrderByCreatedBy($order);
                break;
            default:
                $depreciations = $depreciations->orderBy($column_sort, $order);
                break;
        }

        $depreciations = $depreciations->skip($offset)->take($limit)->get();

        return (new DepreciationsTransformer)->transformDepreciations($depreciations, $total);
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
        $this->authorize('create', Depreciation::class);
        $depreciation = new Depreciation;
        $depreciation->fill($request->all());

        if ($depreciation->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', $depreciation, trans('admin/depreciations/message.create.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $depreciation->getErrors()));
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
    public function show($id): JsonResponse|array
    {
        $this->authorize('view', Depreciation::class);
        // Match index()'s eager load so isDeletable() (via available_actions.delete
        // and bulk_selectable.delete) reads the preloaded counts instead of firing
        // three fallback ->count() queries per show call.
        $depreciation = Depreciation::withCount('assets as assets_count')
            ->withCount('models as models_count')
            ->withCount('licenses as licenses_count')
            ->findOrFail($id);

        return (new DepreciationsTransformer)->transformDepreciation($depreciation);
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
        $this->authorize('update', Depreciation::class);
        $depreciation = Depreciation::findOrFail($id);
        $depreciation->fill($request->all());

        if ($depreciation->save()) {
            return response()->json(Helper::formatStandardApiResponse('success', $depreciation, trans('admin/depreciations/message.update.success')));
        }

        return response()->json(Helper::formatStandardApiResponse('error', null, $depreciation->getErrors()));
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
        $this->authorize('delete', Depreciation::class);
        $depreciation = Depreciation::findOrFail($id);
        $this->authorize('delete', $depreciation);

        try {
            DestroyDepreciationAction::run($depreciation);
        } catch (ItemStillHasAssets|ItemStillHasAssetModels|ItemStillHasLicenses $e) {
            return response()->json(Helper::formatStandardApiResponse('error', null, trans('admin/depreciations/message.assoc_users')));
        }

        return response()->json(Helper::formatStandardApiResponse('success', null, trans('admin/depreciations/message.delete.success')));
    }
}
