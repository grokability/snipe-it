<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Company;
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

#[Name('delete_company')]
#[Title('Delete Company')]
#[Description('Soft-delete a Snipe-IT company by numeric ID or name')]
#[IsDestructive]
class DeleteCompanyTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Delete)) {
            return $denied;
        }

        if (! Gate::allows('delete', Company::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'id' => 'nullable|integer',
            'name' => 'nullable|string|max:255',
        ]);

        $company = $this->resolveCompany($request);

        if (! $company || ! Gate::allows('delete', $company)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.company')])));
        }

        if (! $company->isDeletable()) {
            return Response::make(Response::error(trans('admin/companies/message.assoc_users')));
        }

        $name = $company->name;

        $company->delete();

        return $this->structuredResponse(
            trans('mcp.company_deleted', ['name' => $name]),
            [
                'success' => true,
                'message' => trans('mcp.company_deleted', ['name' => $name]),
                'name' => $name,
            ]
        );
    }

    private function resolveCompany(Request $request): ?Company
    {
        if ($request->filled('id')) {
            return Company::find($request->get('id'));
        }
        if ($request->filled('name')) {
            return Company::where('name', $request->get('name'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the company to delete'),
            'name' => $schema->string()->description('Name of the company to delete'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the deletion succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'name' => $schema->string()->description('Name of the deleted company'),
        ];
    }
}
