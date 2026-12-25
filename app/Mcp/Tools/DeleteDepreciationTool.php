<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Depreciation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;

#[Name('delete_depreciation')]
#[Title('Delete Depreciation')]
#[Description('Soft-delete a Snipe-IT depreciation schedule by numeric ID or name')]
#[IsDestructive]
class DeleteDepreciationTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Delete)) {
            return $denied;
        }

        if (! Gate::allows('delete', Depreciation::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
        ]);

        $dep = $this->resolveDepreciation($request);

        if (! $dep || ! Gate::allows('delete', $dep)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.depreciation')])));
        }

        if (! $dep->isDeletable()) {
            return Response::make(Response::error(trans('admin/depreciations/message.assoc_users')));
        }

        $name = $dep->name;

        $dep->delete();

        return $this->structuredResponse(
            trans('mcp.depreciation_deleted', ['name' => $name]),
            [
                'success' => true,
                'message' => trans('mcp.depreciation_deleted', ['name' => $name]),
                'name' => $name,
            ]
        );
    }

    private function resolveDepreciation(Request $request): ?Depreciation
    {
        if ($request->filled('id')) {
            return Depreciation::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Depreciation::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the depreciation to delete'),
            'name' => $schema->string()->description('Name of the depreciation to delete'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the deletion succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'name' => $schema->string()->description('Name of the deleted depreciation'),
        ];
    }
}
