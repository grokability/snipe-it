<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Http\Requests\AdjustQuantityRequest;
use App\Http\Traits\HandlesAdjustQuantity;
use App\Mcp\Traits\ResolvesForeignKeyByName;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Accessory;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Supplier;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('adjust_item_quantity')]
#[Title('Adjust Item Quantity')]
#[Description('Record a replenishment (positive amount), correction (negative), or physical-count audit (zero) on a consumable, accessory, or component. Positive adjustments write a new order line to the Orders ledger with the supplied acquisition metadata (supplier, date, order number, unit cost). Negative and zero adjustments only touch the action-log audit trail. Licenses are out of scope (seat management is a separate flow). Assets are out of scope (they are 1:1 with their initial transaction).')]
class AdjustItemQuantityTool extends Tool
{
    use AuthorizesRequests;
    use HandlesAdjustQuantity;
    use ResolvesForeignKeyByName;
    use SnipeMcpTool;

    /**
     * item_type values accepted by this tool, mapped to the backing
     * model class. Scope is deliberately limited to the three types
     * that use the AdjustsQuantity trait.
     *
     * @var array<string, class-string<\Illuminate\Database\Eloquent\Model>>
     */
    private const ITEM_TYPE_MAP = [
        'consumable' => Consumable::class,
        'accessory' => Accessory::class,
        'component' => Component::class,
    ];

    /**
     * @var list<array{0: string, 1: string, 2: class-string<\Illuminate\Database\Eloquent\Model>}>
     */
    protected array $foreignKeys = [
        ['supplier_id', 'supplier_name', Supplier::class],
    ];

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Write)) {
            return $denied;
        }

        $itemType = strtolower((string) $request->get('item_type', ''));
        $modelClass = self::ITEM_TYPE_MAP[$itemType] ?? null;
        if ($modelClass === null) {
            return Response::make(Response::error(trans('mcp.adjust_quantity_unsupported_item_type', [
                'types' => implode(', ', array_keys(self::ITEM_TYPE_MAP)),
            ])));
        }

        $item = $modelClass::find($request->get('item_id'));
        if (! $item || ! Gate::allows('update', $item)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', [
                'model' => trans('general.'.$itemType),
            ])));
        }

        try {
            $resolvedFks = $this->resolveForeignKeys($request);
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }
        $input = array_merge($request->all(), $resolvedFks);

        try {
            Validator::make($input, (new AdjustQuantityRequest)->rules())->validate();
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        // Illuminate\Http\Request defaults to GET method when
        // constructed, so input() reads from the query bag. Pass the
        // input array as the first constructor arg (query) so
        // runAdjustQuantity's $request->input('amount') resolves.
        $adjustRequest = new AdjustQuantityRequest($input);
        $storageKey = \App\Http\Controllers\Controller::getMapClassUrlSegment()[$modelClass] ?? $itemType;

        $error = $this->runAdjustQuantity($adjustRequest, $item, $storageKey);

        if ($error !== null) {
            return Response::make(Response::error($error));
        }

        $fresh = $item->fresh();

        return $this->structuredResponse(
            trans('general.adjust_quantity_success'),
            [
                'success' => true,
                'message' => trans('general.adjust_quantity_success'),
                'item_type' => $itemType,
                'id' => $fresh->id,
                'name' => $fresh->name,
                'qty' => (int) $fresh->qty,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'item_type' => $schema->string()->description('One of: consumable, accessory, component (required). Licenses and assets are not supported here.'),
            'item_id' => $schema->integer()->description('ID of the item to adjust (required)'),
            'amount' => $schema->integer()->description('Signed delta. Positive = replenish, negative = correction / consumption / loss, zero = physical-count confirmation (required).'),
            'note' => $schema->string()->description('Reason for the adjustment. Required when the instance\'s "require adjust-quantity notes" setting is on.'),
            'order_number' => $schema->string()->description('Order / invoice / PO number. Only honored for positive adjustments.'),
            'supplier_id' => $schema->integer()->description('Supplier ID for the acquisition. Alternative: supplier_name.'),
            'supplier_name' => $schema->string()->description('Supplier name. Resolved to an ID server-side.'),
            'purchase_date' => $schema->string()->description('Purchase date (YYYY-MM-DD). Only honored for positive adjustments.'),
            'unit_cost' => $schema->number()->description('Per-unit cost for this acquisition. Only honored for positive adjustments.'),
            'currency' => $schema->string()->description('Currency code for this acquisition.'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the adjustment was recorded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'item_type' => $schema->string()->description('Echo of the adjusted item type'),
            'id' => $schema->integer()->description('Item ID'),
            'name' => $schema->string()->description('Item name'),
            'qty' => $schema->integer()->description('New on-hand quantity after the adjustment'),
        ];
    }
}
