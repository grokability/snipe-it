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

#[Name('list_companies')]
#[Title('List Companies')]
#[Description('Search and list Snipe-IT companies with optional filtering and pagination')]
#[IsReadOnly]
class ListCompaniesTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Read)) {
            return $denied;
        }

        if (! Gate::allows('view', Company::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'search' => 'nullable|string|max:255',
            'limit' => 'nullable|integer|min:1|max:'.config('app.max_results'),
            'offset' => 'nullable|integer|min:0',
        ]);

        $companies = Company::withCount([
            'assets as assets_count' => fn ($q) => $q->AssetsForShow(),
        ])->withCount('licenses as licenses_count', 'users as users_count');

        if ($request->filled('search')) {
            $companies->TextSearch($request->get('search'));
        }

        $companies->orderBy('created_at', 'desc');

        $total = $companies->count();
        $limit = $request->filled('limit') ? max(1, min(config('app.max_results'), (int) $request->get('limit'))) : 25;
        $offset = $request->filled('offset') ? (int) $request->get('offset') : 0;

        $results = $companies->skip($offset)->take($limit)->get();

        $companiesData = $results->map(fn (Company $company): array => [
            'id' => $company->id,
            'name' => $company->name,
            'phone' => $company->phone,
            'fax' => $company->fax,
            'email' => $company->email,
            'assets_count' => $company->assets_count,
            'licenses_count' => $company->licenses_count,
            'users_count' => $company->users_count,
        ])->values()->all();

        return $this->structuredResponse(
            trans('mcp.list_companies', ['total' => $total, 'count' => count($companiesData)]),
            [
                'total' => $total,
                'offset' => $offset,
                'limit' => $limit,
                'companies' => $companiesData,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Keyword to search across company name, phone, fax, email'),
            'limit' => $schema->number()->description('Number of results to return (default: 25, max: '.config('app.max_results').')'),
            'offset' => $schema->number()->description('Number of results to skip for pagination (default: 0)'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->number()->description('Total number of matching companies')->required(),
            'offset' => $schema->number()->description('Current pagination offset')->required(),
            'limit' => $schema->number()->description('Results per page')->required(),
            'companies' => $schema->array()->description('List of companies')->required(),
        ];
    }
}
