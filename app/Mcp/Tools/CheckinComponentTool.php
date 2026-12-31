<?php

namespace App\Mcp\Tools;

use App\Enums\ActionType;
use App\Enums\McpScope;
use App\Events\CheckoutableCheckedIn;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Asset;
use App\Models\Component;
use Carbon\Carbon;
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

#[Name('checkin_component')]
#[Title('Checkin Component')]
#[Description('Check in one or more units of a Snipe-IT component from an asset using the checkout record ID')]
class CheckinComponentTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Checkin)) {
            return $denied;
        }

        $request->validate([
            'component_asset_id' => 'required|integer',
            'checkin_qty' => 'nullable|integer|min:1',
            'note' => 'nullable|string|max:65535',
        ]);

        // DB::table()->find() returns stdClass|null at runtime but
        // the query-builder signature types it as object|array|null.
        // Narrow via is_object() so property access on $componentAsset
        // is typed cleanly below.
        $componentAsset = DB::table('components_assets')->find($request->get('component_asset_id'));
        if (! is_object($componentAsset)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.component')])));
        }

        $component = Component::find($componentAsset->component_id);
        if (! $component || ! Gate::allows('checkin', $component)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.component')])));
        }

        $checkinQty = (int) $request->get('checkin_qty', $componentAsset->assigned_qty ?? 1);
        $asset = Asset::find($componentAsset->asset_id);
        $txnError = null;
        $remaining = null;

        try {
            $component->logAndSave(ActionType::CheckinFrom, function ($component) use ($componentAsset, $checkinQty, $asset, $request, &$txnError, &$remaining): void {
                // Re-read the pivot inside the Component lock and
                // re-validate the requested checkin_qty against the
                // freshly-locked assigned_qty. Without this a concurrent
                // partial check-in on the same pivot would lose updates.
                // See GHSA-2wvj-r6cj-w6w9.
                $pivot = DB::table('components_assets')
                    ->where('id', $componentAsset->id)
                    ->lockForUpdate()
                    ->first();

                if (! $pivot) {
                    $txnError = trans('general.generic_model_not_found', ['model' => trans('general.component')]);
                    throw new \DomainException('Component pivot disappeared before checkin could complete.');
                }

                if ($checkinQty > (int) $pivot->assigned_qty) {
                    $txnError = trans('validation.between.numeric', [
                        'attribute' => 'checkin_qty',
                        'min' => 1,
                        'max' => $pivot->assigned_qty,
                    ]);
                    throw new \DomainException('Checkin quantity exceeds assigned quantity.');
                }

                $remaining = (int) $pivot->assigned_qty - $checkinQty;

                if ($remaining === 0) {
                    DB::table('components_assets')->where('id', $componentAsset->id)->delete();
                } else {
                    DB::table('components_assets')->where('id', $componentAsset->id)->update(['assigned_qty' => $remaining]);
                }
                $component->setLogTarget($asset);
                $component->setLogNote($request->get('note'));
                $component->setLogActionDate(Carbon::now());
            });
        } catch (\DomainException) {
            return Response::make(Response::error($txnError ?? trans('mcp.update_failed', ['error' => ''])));
        }

        event(new CheckoutableCheckedIn($component, $asset, auth()->user(), $request->get('note'), Carbon::now()));

        return $this->structuredResponse(
            trans('mcp.component_checked_in', ['name' => $component->name]),
            [
                'success' => true,
                'message' => trans('mcp.component_checked_in', ['name' => $component->name]),
                'component_id' => $component->id,
                'component_name' => $component->name,
                'checkin_qty' => $checkinQty,
                'qty_still_checked_out' => $remaining,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'component_asset_id' => $schema->number()->description('ID of the checkout record to check in (returned by checkout_component)'),
            'checkin_qty' => $schema->number()->description('Number of units to check in (default: all assigned units)'),
            'note' => $schema->string()->description('Optional checkin note'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the checkin succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'component_id' => $schema->number()->description('Numeric ID of the component'),
            'component_name' => $schema->string()->description('Name of the component'),
            'checkin_qty' => $schema->number()->description('Number of units checked in'),
            'qty_still_checked_out' => $schema->number()->description('Units remaining checked out on this record (0 means fully returned)'),
        ];
    }
}
