<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Manufacturer;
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

#[Name('show_manufacturer')]
#[Title('Show Manufacturer')]
#[Description('Show details of a Snipe-IT manufacturer identified by numeric ID or name')]
#[IsReadOnly]
class ShowManufacturerTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Read)) {
            return $denied;
        }

        $request->validate([
            'id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
        ]);

        if (! $request->filled('id') && ! $request->filled('name')) {
            return Response::make(Response::error(trans('mcp.id_or_name_required')));
        }

        $manufacturer = $this->resolveManufacturer($request);

        if (! $manufacturer || ! Gate::allows('view', $manufacturer)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.manufacturer')])));
        }

        $manufacturer->loadCount('assets as assets_count');

        return $this->structuredResponse(
            trans('mcp.manufacturer_found', ['name' => $manufacturer->name]),
            [
                'id' => $manufacturer->id,
                'name' => $manufacturer->name,
                'url' => $manufacturer->url,
                'support_url' => $manufacturer->support_url,
                'support_email' => $manufacturer->support_email,
                'support_phone' => $manufacturer->support_phone,
                'warranty_lookup_url' => $manufacturer->warranty_lookup_url,
                'assets_count' => $manufacturer->assets_count,
                'notes' => $manufacturer->notes,
                'created_at' => $manufacturer->created_at?->toISOString(),
                'updated_at' => $manufacturer->updated_at?->toISOString(),
            ]
        );
    }

    private function resolveManufacturer(Request $request): ?Manufacturer
    {
        if ($request->filled('id')) {
            return Manufacturer::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Manufacturer::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the manufacturer to show'),
            'name' => $schema->string()->description('Name of the manufacturer to show'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the manufacturer'),
            'name' => $schema->string()->description('Manufacturer name')->required(),
            'url' => $schema->string()->description('Manufacturer website URL')->nullable(),
            'support_url' => $schema->string()->description('Support website URL')->nullable(),
            'support_email' => $schema->string()->description('Support email address')->nullable(),
            'support_phone' => $schema->string()->description('Support phone number')->nullable(),
            'warranty_lookup_url' => $schema->string()->description('Warranty lookup URL')->nullable(),
            'assets_count' => $schema->number()->description('Number of assets from this manufacturer'),
            'notes' => $schema->string()->description('Notes')->nullable(),
            'created_at' => $schema->string()->description('Creation timestamp')->nullable(),
            'updated_at' => $schema->string()->description('Last update timestamp')->nullable(),
        ];
    }
}
