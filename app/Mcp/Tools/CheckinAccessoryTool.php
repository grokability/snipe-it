<?php

namespace App\Mcp\Tools;

use App\Enums\ActionType;
use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use DomainException;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('checkin_accessory')]
#[Title('Checkin Accessory')]
#[Description('Check in a Snipe-IT accessory checkout record by its checkout ID')]
class CheckinAccessoryTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        $denied = $this->scopeDenied(McpScope::Checkin);
        if ($denied) {
            return $denied;
        }

        $request->validate([
            'checkout_id' => 'required|integer',
            'note' => 'nullable|string|max:65535',
        ]);

        $checkout = AccessoryCheckout::find($request->get('checkout_id'));
        $accessory = $checkout ? Accessory::find($checkout->accessory_id) : null;

        if (! $checkout || ! $accessory || ! Gate::allows('checkin', $accessory)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.accessory')])));
        }

        $target = $checkout->assigned_type && $checkout->assigned_to
            ? $checkout->assigned_type::find($checkout->assigned_to)
            : null;
        $checkoutId = $checkout->id;

        try {
            $accessory->logAndSave(ActionType::CheckinFrom, function (Accessory $locked) use ($checkoutId, $target, $request): void {
                // Re-read the checkout row inside the Accessory lock
                // and lock it for update before deleting. Without this,
                // two concurrent check-ins against the same checkout
                // would both log a successful check-in even though only
                // one DELETE actually affected a row.
                // See GHSA-2wvj-r6cj-w6w9.
                $lockedCheckout = AccessoryCheckout::whereKey($checkoutId)->lockForUpdate()->first();
                if (! $lockedCheckout) {
                    throw new DomainException('Accessory checkout disappeared before checkin could complete.');
                }
                if (! $lockedCheckout->delete()) {
                    throw new DomainException('Accessory checkout could not be deleted.');
                }
                $locked->setLogTarget($target);
                $locked->setLogNote($request->get('note'));
                $locked->setLogLocation(null);
            });
        } catch (DomainException) {
            return Response::make(Response::error(trans('mcp.checkin_failed')));
        }

        return $this->structuredResponse(
            trans('mcp.accessory_checked_in', ['name' => $accessory->name]),
            [
                'success' => true,
                'message' => trans('mcp.accessory_checked_in', ['name' => $accessory->name]),
                'accessory_id' => $accessory->id,
                'accessory_name' => $accessory->name,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'checkout_id' => $schema->number()->description('ID of the checkout record to check in (returned by checkout_accessory)'),
            'note' => $schema->string()->description('Optional checkin note'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the checkin succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'accessory_id' => $schema->number()->description('Numeric ID of the accessory'),
            'accessory_name' => $schema->string()->description('Name of the accessory'),
        ];
    }
}
