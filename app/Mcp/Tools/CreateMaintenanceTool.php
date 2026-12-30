<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\ResolvesForeignKeyByName;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Asset;
use App\Models\Maintenance;
use App\Models\MaintenanceType;
use App\Models\Supplier;
use Illuminate\Contracts\JsonSchema\JsonSchema;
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

#[Name('create_maintenance')]
#[Title('Create Maintenance')]
#[Description('Create a new maintenance record attached to an asset')]
class CreateMaintenanceTool extends Tool
{
    use ResolvesForeignKeyByName;
    use SnipeMcpTool;

    /**
     * @var list<array{0: string, 1: string, 2: class-string<\Illuminate\Database\Eloquent\Model>}>
     */
    protected array $foreignKeys = [
        ['maintenance_type_id', 'maintenance_type_name', MaintenanceType::class],
        ['supplier_id', 'supplier_name', Supplier::class],
    ];

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Write)) {
            return $denied;
        }

        if (! Gate::allows('update', Asset::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        // Resolve name-based FK inputs to numeric IDs before validation
        // so the downstream rules + fill see a consistent shape.
        // Lookups run through the model's normal global scopes, so a
        // non-superuser in a locked-down FMCS install gets a not-found
        // error for a name that only exists in a tenant they cannot
        // see, matching the UI's "that record does not exist" posture.
        $resolvedFks = $this->resolveForeignKeys($request);

        // MCP-specific lookup: asset_id OR asset_tag. These aren't
        // persisted so they stay as an inline pre-validation step.
        try {
            Validator::make($request->all(), [
                'asset_id' => 'required_without:asset_tag|nullable|integer|exists:assets,id',
                'asset_tag' => 'required_without:asset_id|nullable|string|max:191',
            ])->validate();
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $asset = $request->filled('asset_tag')
            ? Asset::where('asset_tag', $request->get('asset_tag'))->first()
            : Asset::find($request->get('asset_id'));

        if (! $asset || ! Gate::allows('update', $asset)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.asset')])));
        }

        // Build input with MCP aliases mapped to model column names.
        // The maintenances table went polymorphic so maintenances can
        // attach to any checkoutable item type. Pinning item_type to
        // Asset here matches the tool's current surface, which is
        // asset-scoped. `asset_id` + `asset_tag` are stripped so the
        // caller's input cannot re-point the maintenance at a different
        // asset via Maintenance::setAssetIdAttribute() during fill().
        $raw = $request->all();
        unset($raw['asset_id'], $raw['asset_tag']);
        $input = array_merge($raw, $resolvedFks, [
            'item_id' => $asset->id,
            'item_type' => Asset::class,
            // `title` is the MCP-facing name for `name`. `completion_date`
            // is a back-compat alias for `expected_completion_date`.
            'name' => $request->get('title', $request->get('name')),
            'expected_completion_date' => $request->get('expected_completion_date', $request->get('completion_date')),
            'start_date' => $request->filled('start_date') ? $request->get('start_date') : now()->format('Y-m-d'),
            // is_warranty is a NOT NULL boolean column on the table.
            // Default absent inputs to false so fill() lands an explicit
            // bool instead of leaving it null at insert time.
            'is_warranty' => $request->boolean('is_warranty'),
        ]);

        $maintenance = new Maintenance;
        try {
            $validated = Validator::make($input, $maintenance->getPreparedRules())->validate();
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $maintenance->fill(array_merge($input, $validated));
        // Authoritative assignment after fill so even if an unsafe key
        // ever slips through the strip above and sets a hostile
        // item_id via a mutator, the correct asset wins.
        $maintenance->item_id = $asset->id;
        $maintenance->item_type = Asset::class;
        $maintenance->created_by = auth()->id();

        // Actual completion marks the maintenance as done. Both
        // completion fields are set via direct assignment (not fill)
        // so attribution is always auth()->id(), never caller input.
        if ($request->filled('completed_at')) {
            $maintenance->completed_at = $request->get('completed_at');
            $maintenance->completed_by = auth()->id();
        }

        if ($maintenance->save()) {
            return $this->structuredResponse(
                trans('mcp.maintenance_created', ['name' => $maintenance->name]),
                [
                    'success' => true,
                    'message' => trans('mcp.maintenance_created', ['name' => $maintenance->name]),
                    'id' => $maintenance->id,
                    'name' => $maintenance->name,
                    'item_type' => class_basename($maintenance->item_type),
                    'item_id' => $maintenance->item_id,
                    'asset_tag' => $asset->asset_tag,
                ]
            );
        }

        return Response::make(Response::error(trans('mcp.create_failed', ['error' => $maintenance->getErrors()->first()])));
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'asset_id' => $schema->number()->description('Numeric ID of the asset the maintenance is for. One of asset_id or asset_tag is required.'),
            'asset_tag' => $schema->string()->description('Asset tag of the asset the maintenance is for. One of asset_id or asset_tag is required.'),
            'title' => $schema->string()->description('Maintenance title/name (required)'),
            'maintenance_type_id' => $schema->number()->description('maintenance_types.id row identifying the type of work (required). Use list-style tools to discover available types. Alternative: maintenance_type_name.'),
            'maintenance_type_name' => $schema->string()->description('Maintenance type name. Resolved to an ID server-side.'),
            'supplier_id' => $schema->number()->description('Supplier who performed or will perform the work. Alternative: supplier_name.'),
            'supplier_name' => $schema->string()->description('Supplier name. Resolved to an ID server-side.'),
            'is_warranty' => $schema->boolean()->description('Whether this is covered by warranty (defaults to false)'),
            'cost' => $schema->number()->description('Cost in the installs currency'),
            'start_date' => $schema->string()->description('Work start date (YYYY-MM-DD, defaults to today)'),
            'expected_completion_date' => $schema->string()->description('Planned completion date (YYYY-MM-DD). Use when the maintenance is still open.'),
            'completion_date' => $schema->string()->description('Alias for expected_completion_date for backwards compat'),
            'completed_at' => $schema->string()->description('Actual completion timestamp (YYYY-MM-DD or YYYY-MM-DD HH:MM:SS). Set this to mark the maintenance done.'),
            'notes' => $schema->string()->description('Free-form notes'),
            'responsible_party_id' => $schema->number()->description('Technician user ID responsible for the work'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the maintenance was created'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'id' => $schema->number()->description('Numeric ID of the new maintenance record'),
            'name' => $schema->string()->description('Name/title of the maintenance'),
            'item_type' => $schema->string()->description('Basename of the polymorphic parent model (usually Asset)'),
            'item_id' => $schema->number()->description('Numeric ID of the polymorphic parent'),
            'asset_tag' => $schema->string()->description('Asset tag of the parent asset'),
        ];
    }
}
