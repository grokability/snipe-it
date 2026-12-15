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
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('show_company')]
#[Title('Show Company Details')]
#[Description('Look up a single Snipe-IT company by numeric ID or name and return its full details')]
#[IsReadOnly]
class ShowCompanyTool extends Tool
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

        $company = null;

        if ($request->filled('id')) {
            $company = Company::withCount([
                'assets as assets_count' => fn ($q) => $q->AssetsForShow(),
            ])->withCount('users as users_count')->find($request->get('id'));
        } elseif ($request->filled('name')) {
            $company = Company::withCount([
                'assets as assets_count' => fn ($q) => $q->AssetsForShow(),
            ])->withCount('users as users_count')->where('name', $request->get('name'))->first();
        } else {
            return Response::make(Response::error(trans('mcp.id_or_name_required')));
        }

        if (! $company || ! Gate::allows('view', $company)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.company')])));
        }

        return $this->structuredResponse(
            trans('mcp.company_found', ['name' => $company->name]),
            [
                'id' => $company->id,
                'name' => $company->name,
                'phone' => $company->phone,
                'fax' => $company->fax,
                'email' => $company->email,
                'assets_count' => $company->assets_count,
                'users_count' => $company->users_count,
                'notes' => $company->notes,
                'created_at' => $company->created_at?->format('Y-m-d H:i:s'),
                'updated_at' => $company->updated_at?->format('Y-m-d H:i:s'),
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric ID of the company to look up'),
            'name' => $schema->string()->description('Name of the company to look up'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric company ID'),
            'name' => $schema->string()->description('Company name'),
            'phone' => $schema->string()->description('Company phone number')->nullable(),
            'fax' => $schema->string()->description('Company fax number')->nullable(),
            'email' => $schema->string()->description('Company email address')->nullable(),
            'assets_count' => $schema->number()->description('Number of assets belonging to this company'),
            'users_count' => $schema->number()->description('Number of users belonging to this company'),
            'notes' => $schema->string()->description('Notes')->nullable(),
            'created_at' => $schema->string()->description('Creation timestamp')->nullable(),
            'updated_at' => $schema->string()->description('Last update timestamp')->nullable(),
        ];
    }
}
