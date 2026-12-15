<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Helpers\Helper;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Asset;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('show_asset')]
#[Title('Show Asset Details')]
#[Description('Look up a single Snipe-IT asset by asset tag or numeric ID and return its full details')]
#[IsReadOnly]
class ShowAssetTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Read)) {
            return $denied;
        }

        $request->validate([
            'asset_tag' => 'nullable|max:100',
            'serial' => 'nullable|string|max:255',
            'id' => 'nullable|integer',
        ]);

        $with = ['status', 'model.category', 'model.manufacturer', 'model.custom_fieldset.fields', 'location', 'defaultLoc', 'company', 'supplier', 'adminuser'];
        $withCount = [
            'maintenances as maintenance_count',
            'maintenances as open_maintenance_count' => fn ($q) => $q->whereNull('completed_at'),
        ];
        $asset = null;

        $baseQuery = Asset::with($with)
            ->withCount($withCount)
            ->withSum('maintenances as maintenance_cost_total', 'cost');

        if ($request->filled('asset_tag')) {
            $asset = (clone $baseQuery)->where('asset_tag', $request->get('asset_tag'))->first();
        } elseif ($request->filled('serial')) {
            $asset = (clone $baseQuery)->where('serial', $request->get('serial'))->first();
        } elseif ($request->filled('id')) {
            $asset = $baseQuery->find($request->get('id'));
        }

        if (! $asset || ! Gate::allows('view', $asset)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.asset')])));
        }

        return $this->structuredResponse(
            trans('mcp.asset_found', ['asset_tag' => $asset->asset_tag]),
            $this->formatAsset($asset)
        );
    }

    private function formatAsset(Asset $asset): array
    {
        return [
            'id' => $asset->id,
            'asset_tag' => $asset->asset_tag,
            'name' => $asset->name,
            'serial' => $asset->serial,
            'status' => $asset->status?->name,
            'status_type' => $asset->status?->getStatuslabelType(),
            'model' => $asset->model?->name,
            'model_number' => $asset->model?->model_number,
            'category' => $asset->model?->category?->name,
            'manufacturer' => $asset->model?->manufacturer?->name,
            'company' => $asset->company?->name,
            'location' => $asset->location?->name,
            'rtd_location' => $asset->defaultLoc?->name,
            'supplier' => $asset->supplier?->name,
            'assigned_to_id' => $asset->assigned_to,
            'assigned_to_type' => $asset->assigned_type ? class_basename($asset->assigned_type) : null,
            'notes' => $asset->notes,
            'order_number' => $asset->order_number,
            'purchase_date' => $asset->purchase_date?->format('Y-m-d'),
            'purchase_cost' => $asset->purchase_cost,
            'warranty_months' => $asset->warranty_months,
            'last_checkout' => $asset->last_checkout,
            'last_checkin' => $asset->last_checkin,
            'expected_checkin' => $asset->expected_checkin,
            'last_audit_date' => $asset->last_audit_date,
            'created_at' => $asset->created_at?->format('Y-m-d H:i:s'),
            'updated_at' => $asset->updated_at?->format('Y-m-d H:i:s'),
            'maintenance_count' => (int) ($asset->maintenance_count ?? 0),
            'open_maintenance_count' => (int) ($asset->open_maintenance_count ?? 0),
            'maintenance_cost_total' => (float) ($asset->getAttribute('maintenance_cost_total') ?? 0),
            'custom_fields' => $this->buildCustomFields($asset) ?: new \stdClass,
        ];
    }

    /**
     * Mirrors AssetsTransformer's custom_fields emission so the MCP shape
     * matches the HTTP API. Encrypted fields respect
     * assets.view.encrypted_custom_fields. Date / datetime fields are
     * formatted through Helper::getFormattedDateObject. Markdown fields
     * are rendered the same way the HTTP transformer renders them.
     *
     * Returns an empty array when the asset's model has no custom_fieldset.
     *
     * @return array<string, array{field: string, value: string, field_format: string, element: string}>
     */
    private function buildCustomFields(Asset $asset): array
    {
        $custom_fieldset = $asset->model?->custom_fieldset;
        if (! $custom_fieldset || $custom_fieldset->fields->isEmpty()) {
            return [];
        }

        $fields = [];

        foreach ($custom_fieldset->fields as $field) {
            $raw = $asset->{$field->db_column};

            if ($field->isFieldDecryptable($raw)) {
                // Decryption is handled transparently by the SnipeCrypt cast
                // applied to encrypted custom-field attributes
                $value = Gate::allows('assets.view.encrypted_custom_fields')
                    ? $raw
                    : strtoupper(trans('admin/custom_fields/general.encrypted'));

                if ($field->format == 'DATE' || $field->format == 'DATETIME') {
                    $value = Gate::allows('assets.view.encrypted_custom_fields')
                        ? Helper::getFormattedDateObject($value, $field->format == 'DATETIME' ? 'datetime' : 'date', false)
                        : strtoupper(trans('admin/custom_fields/general.encrypted'));
                }

                $rendered = ($field->element == 'markdown-textarea' && Gate::allows('assets.view.encrypted_custom_fields'))
                    ? Helper::renderMarkdown($value)
                    : e($value);
            } else {
                $value = $raw;

                if (in_array($field->format, ['DATE', 'DATETIME']) && ! is_null($value) && $value != '') {
                    $value = Helper::getFormattedDateObject($value, $field->format == 'DATETIME' ? 'datetime' : 'date', false);
                }

                $rendered = ($field->element == 'markdown-textarea')
                    ? Helper::renderMarkdown($value)
                    : e($value);
            }

            $fields[$field->name] = [
                'field' => e($field->db_column),
                'value' => $rendered,
                'field_format' => $field->format,
                'element' => $field->element,
            ];
        }

        return $fields;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'asset_tag' => $schema->string()
                ->description('The asset tag of the asset to look up'),
            'serial' => $schema->string()
                ->description('The serial number of the asset to look up'),
            'id' => $schema->number()
                ->description('The numeric ID of the asset to look up'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric asset ID'),
            'asset_tag' => $schema->string()->description('Asset tag'),
            'name' => $schema->string()->description('Asset name')->nullable(),
            'serial' => $schema->string()->description('Serial number')->nullable(),
            'status' => $schema->string()->description('Status label name')->nullable(),
            'status_type' => $schema->string()->description('Status type: deployable, pending, or archived')->nullable(),
            'model' => $schema->string()->description('Asset model name')->nullable(),
            'model_number' => $schema->string()->description('Model number')->nullable(),
            'category' => $schema->string()->description('Category name')->nullable(),
            'manufacturer' => $schema->string()->description('Manufacturer name')->nullable(),
            'company' => $schema->string()->description('Company name')->nullable(),
            'location' => $schema->string()->description('Current location name')->nullable(),
            'rtd_location' => $schema->string()->description('Default return-to-deploy location name')->nullable(),
            'assigned_to_id' => $schema->number()->description('ID of the entity this asset is currently assigned to')->nullable(),
            'assigned_to_type' => $schema->string()->description('Type of entity assigned to: User, Asset, or Location')->nullable(),
            'purchase_date' => $schema->string()->description('Purchase date (YYYY-MM-DD)')->nullable(),
            'purchase_cost' => $schema->string()->description('Purchase cost')->nullable(),
            'last_checkout' => $schema->string()->description('Date of last checkout')->nullable(),
            'last_checkin' => $schema->string()->description('Date of last checkin')->nullable(),
            'maintenance_count' => $schema->number()->description('Total maintenance records on this asset'),
            'open_maintenance_count' => $schema->number()->description('Open maintenances (completed_at is null)'),
            'maintenance_cost_total' => $schema->number()->description('Sum of maintenance cost across all records on this asset'),
            'custom_fields' => $schema->object()->description('Per-field custom data defined on the asset model\'s custom_fieldset. Keys are field names (e.g. "CPU", "RAM GB"). Each value is `{field, value, field_format, element}`. Empty object when the model has no custom_fieldset. Mirrors the HTTP API shape.'),
        ];
    }
}
