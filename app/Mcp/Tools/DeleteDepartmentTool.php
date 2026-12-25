<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Department;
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

#[Name('delete_department')]
#[Title('Delete Department')]
#[Description('Soft-delete a Snipe-IT department. The department must have no users assigned to it.')]
#[IsDestructive]
class DeleteDepartmentTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Delete)) {
            return $denied;
        }

        if (! Gate::allows('delete', Department::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
        ]);

        $department = $this->resolveDepartment($request);

        if (! $department || ! Gate::allows('delete', $department)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.department')])));
        }

        if (! $department->isDeletable()) {
            return Response::make(Response::error(trans('admin/departments/message.assoc_users')));
        }

        $name = $department->name;

        $department->delete();

        return $this->structuredResponse(
            trans('mcp.department_deleted', ['name' => $name]),
            [
                'success' => true,
                'message' => trans('mcp.department_deleted', ['name' => $name]),
                'name' => $name,
            ]
        );
    }

    private function resolveDepartment(Request $request): ?Department
    {
        if ($request->filled('id')) {
            return Department::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Department::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the department to delete'),
            'name' => $schema->string()->description('Name of the department to delete'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the deletion succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'name' => $schema->string()->description('Name of the deleted department'),
        ];
    }
}
