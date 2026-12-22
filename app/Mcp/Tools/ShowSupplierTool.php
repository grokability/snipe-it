<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Supplier;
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

#[Name('show_supplier')]
#[Title('Show Supplier')]
#[Description('Show details of a Snipe-IT supplier identified by numeric ID or name')]
#[IsReadOnly]
class ShowSupplierTool extends Tool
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

        $supplier = $this->resolveSupplier($request);

        if (! $supplier || ! Gate::allows('view', $supplier)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.supplier')])));
        }

        $supplier->loadCount('assets as assets_count', 'licenses as licenses_count');

        return $this->structuredResponse(
            trans('mcp.supplier_found', ['name' => $supplier->name]),
            [
                'id' => $supplier->id,
                'name' => $supplier->name,
                'address' => $supplier->address,
                'address2' => $supplier->address2,
                'city' => $supplier->city,
                'state' => $supplier->state,
                'country' => $supplier->country,
                'zip' => $supplier->zip,
                'phone' => $supplier->phone,
                'fax' => $supplier->fax,
                'email' => $supplier->email,
                'url' => $supplier->url,
                'contact' => $supplier->contact,
                'notes' => $supplier->notes,
                'assets_count' => $supplier->assets_count,
                'licenses_count' => $supplier->licenses_count,
                'created_at' => $supplier->created_at?->toISOString(),
                'updated_at' => $supplier->updated_at?->toISOString(),
            ]
        );
    }

    private function resolveSupplier(Request $request): ?Supplier
    {
        if ($request->filled('id')) {
            return Supplier::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Supplier::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the supplier to show'),
            'name' => $schema->string()->description('Name of the supplier to show'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the supplier'),
            'name' => $schema->string()->description('Supplier name')->required(),
            'address' => $schema->string()->description('Address line 1')->nullable(),
            'address2' => $schema->string()->description('Address line 2')->nullable(),
            'city' => $schema->string()->description('City')->nullable(),
            'state' => $schema->string()->description('State')->nullable(),
            'country' => $schema->string()->description('Country')->nullable(),
            'zip' => $schema->string()->description('Postal code')->nullable(),
            'phone' => $schema->string()->description('Phone number')->nullable(),
            'fax' => $schema->string()->description('Fax number')->nullable(),
            'email' => $schema->string()->description('Email address')->nullable(),
            'url' => $schema->string()->description('Website URL')->nullable(),
            'contact' => $schema->string()->description('Contact name')->nullable(),
            'notes' => $schema->string()->description('Notes')->nullable(),
            'assets_count' => $schema->number()->description('Number of assets from this supplier'),
            'licenses_count' => $schema->number()->description('Number of licenses from this supplier'),
            'created_at' => $schema->string()->description('Creation timestamp')->nullable(),
            'updated_at' => $schema->string()->description('Last update timestamp')->nullable(),
        ];
    }
}
