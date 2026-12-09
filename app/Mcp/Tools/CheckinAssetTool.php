<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Http\Requests\AssetCheckinRequest;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Asset;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('checkin_asset')]
#[Title('Check In Asset')]
#[Description('Check a currently checked-out Snipe-IT asset back in')]
class CheckinAssetTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Checkin)) {
            return $denied;
        }

        // Shared checkin rules come from AssetCheckinRequest::rulesArray()
        // so the require_checkinout_notes setting (and any future rule
        // additions) stay in sync between HTTP and MCP paths. Catch
        // validation failures and convert to an MCP error response.
        try {
            $request->validate(array_merge(AssetCheckinRequest::rulesArray(), [
                'asset_tag' => 'nullable|max:100',
                'id' => 'nullable|integer',
                'note' => 'nullable|string|max:1000',
            ]));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $asset = $this->resolveAsset($request);

        if (! $asset || ! Gate::allows('checkin', $asset)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.asset')])));
        }

        if (is_null($asset->assignedTo)) {
            return Response::make(Response::error(trans('mcp.asset_not_checked_out', ['asset_tag' => $asset->asset_tag])));
        }

        // Wrap the checkIn in a transaction with a lockForUpdate re-read.
        // If another transaction already nulled assigned_to, bail.
        // Otherwise the row lock is held until this transaction
        // commits, so any concurrent checkin blocks on the SELECT
        // FOR UPDATE and sees the committed null state when it
        // unblocks.
        $outcome = DB::transaction(function () use ($asset, $request) {
            $locked = Asset::withTrashed()->whereKey($asset->id)->lockForUpdate()->first();
            if ($locked === null || $locked->assigned_to === null) {
                return 'already-checked-in';
            }

            return $asset->checkIn(auth()->user(), $request->get('note')) ? 'ok' : 'save-failed';
        });

        if ($outcome === 'already-checked-in') {
            return Response::make(Response::error(trans('mcp.asset_not_checked_out', ['asset_tag' => $asset->asset_tag])));
        }

        if ($outcome === 'save-failed') {
            return Response::make(Response::error(trans('mcp.checkin_failed_error', ['error' => $asset->getErrors()->first()])));
        }

        return $this->structuredResponse(
            trans('mcp.asset_checked_in', ['asset_tag' => $asset->asset_tag]),
            [
                'success' => true,
                'message' => trans('mcp.asset_checked_in', ['asset_tag' => $asset->asset_tag]),
                'asset_tag' => $asset->asset_tag,
                'model' => $asset->model?->name,
                'location' => $asset->location?->name,
            ]
        );
    }

    private function resolveAsset(Request $request): ?Asset
    {
        if ($request->filled('asset_tag')) {
            return Asset::where('asset_tag', $request->get('asset_tag'))
                ->with('model', 'location')
                ->first();
        }

        if ($request->filled('id')) {
            return Asset::with('model', 'location')->find($request->get('id'));
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'asset_tag' => $schema->string()
                ->description('Asset tag of the asset to check in'),
            'id' => $schema->number()
                ->description('Numeric ID of the asset to check in'),
            'note' => $schema->string()
                ->description('Optional note to attach to this checkin'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the checkin succeeded'),
            'error' => $schema->boolean()->description('True if the checkin failed')->nullable(),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'asset_tag' => $schema->string()->description('Asset tag of the checked-in asset'),
            'model' => $schema->string()->description('Model name of the checked-in asset')->nullable(),
            'location' => $schema->string()->description('Location the asset returned to')->nullable(),
        ];
    }
}
