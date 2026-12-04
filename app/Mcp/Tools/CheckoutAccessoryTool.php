<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Events\CheckoutableCheckedOut;
use App\Http\Requests\AccessoryCheckoutRequest;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\Location;
use App\Models\User;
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

#[Name('checkout_accessory')]
#[Title('Checkout Accessory')]
#[Description('Check out a Snipe-IT accessory to a user, location, or asset')]
class CheckoutAccessoryTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        $denied = $this->scopeDenied(McpScope::Checkout);
        if ($denied) {
            return $denied;
        }

        // Shared targeting rules come from AccessoryCheckoutRequest::rulesArray()
        // so exists_undeleted + prohibits + required_without_all stay in
        // sync. Lookup fields (id, name) and the MCP-specific
        // checkout_to_type / note stay inline. Catch validation
        // failures and convert to an MCP error response.
        try {
            $request->validate(array_merge(AccessoryCheckoutRequest::rulesArray(), [
                'id' => 'nullable|integer',
                'name' => 'nullable|string|max:255',
                'checkout_to_type' => 'required|in:user,location,asset',
                'note' => 'nullable|string|max:65535',
            ]));
        } catch (\Illuminate\Validation\ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $accessory = $this->resolveAccessory($request);

        if (! $accessory || ! Gate::allows('checkout', $accessory)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.accessory')])));
        }

        if ($accessory->archived) {
            return Response::make(Response::error(trans('general.cannot_checkout_archived', ['item_type' => strtolower(trans('general.accessory'))])));
        }

        if ($accessory->numRemaining() < 1) {
            return Response::make(Response::error(trans('mcp.no_units_available')));
        }

        $checkoutType = $request->get('checkout_to_type');

        $target = match ($checkoutType) {
            'user' => User::find($request->get('assigned_user')),
            'location' => Location::find($request->get('assigned_location')),
            'asset' => Asset::find($request->get('assigned_asset')),
            default => null,
        };

        if (! $target) {
            return Response::make(Response::error(trans('mcp.checkout_target_not_found', ['type' => $checkoutType])));
        }

        // Reject any resolved target class that isn't in the Checkoutable
        // contract.
        if (! in_array($target::class, Accessory::allowedCheckoutTargetTypes(), true)) {
            return Response::make(Response::error(trans('mcp.checkout_target_not_found', ['type' => $checkoutType])));
        }

        // FMCS target-side gate. Mirrors the REST / web paths.
        if (! $accessory->canCheckoutTo($target)) {
            return Response::make(Response::error(trans('general.error_user_company')));
        }

        // Re-fetch the parent row under lockForUpdate inside a
        // transaction and revalidate stock against the locked snapshot.
        // Matches Api/AccessoriesController::checkout. Without this, two
        // concurrent checkouts can both see the same numRemaining count
        // and over-assign a single-unit accessory.
        return DB::transaction(function () use ($accessory, $target, $checkoutType, $request) {
            $locked = Accessory::whereKey($accessory->id)->lockForUpdate()->first();
            if (! $locked || $locked->numRemaining() < 1) {
                return Response::make(Response::error(trans('mcp.no_units_available')));
            }

            $checkout = new AccessoryCheckout([
                'accessory_id' => $accessory->id,
                'created_at' => Carbon::now(),
                'assigned_to' => $target->id,
                'assigned_type' => $target::class,
                'note' => $request->get('note'),
            ]);
            $checkout->created_by = auth()->id();
            $checkout->saveOrFail();
            $locked->logCheckout($request->get('note'), $target, null, 1);

            event(new CheckoutableCheckedOut(
                $locked,
                $target,
                auth()->user(),
                $request->get('note'),
                1,
            ));

            return $this->structuredResponse(
                trans('mcp.accessory_checked_out', ['name' => $accessory->name]),
                [
                    'success' => true,
                    'message' => trans('mcp.accessory_checked_out', ['name' => $accessory->name]),
                    'accessory_id' => $accessory->id,
                    'accessory_name' => $accessory->name,
                    'checkout_id' => $checkout->id,
                    'checked_out_to_type' => $checkoutType,
                    'checked_out_to_id' => $target->id,
                ]
            );
        });
    }

    private function resolveAccessory(Request $request): ?Accessory
    {
        if ($request->filled('id')) {
            return Accessory::withCount('checkouts as checkouts_count')->find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Accessory::withCount('checkouts as checkouts_count')->where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the accessory to check out'),
            'name' => $schema->string()->description('Name of the accessory to check out'),
            'checkout_to_type' => $schema->string()->description('Target type: user, location, or asset (required)'),
            'assigned_user' => $schema->number()->description('User ID to check out to'),
            'assigned_location' => $schema->number()->description('Location ID to check out to'),
            'assigned_asset' => $schema->number()->description('Asset ID to check out to'),
            'note' => $schema->string()->description('Optional checkout note'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the checkout succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'accessory_id' => $schema->number()->description('Numeric ID of the accessory'),
            'accessory_name' => $schema->string()->description('Name of the accessory'),
            'checkout_id' => $schema->number()->description('ID of the checkout record (use this for checkin)'),
            'checked_out_to_type' => $schema->string()->description('Type of target: user, location, or asset'),
            'checked_out_to_id' => $schema->number()->description('ID of the target'),
        ];
    }
}
