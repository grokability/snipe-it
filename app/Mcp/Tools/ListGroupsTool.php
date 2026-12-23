<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Group;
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

#[Name('list_groups')]
#[Title('List Groups')]
#[Description('List Snipe-IT permission groups with optional search and pagination')]
#[IsReadOnly]
class ListGroupsTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Superadmin)) {
            return $denied;
        }

        if (! Gate::allows('superuser')) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        $request->validate([
            'search' => 'nullable|string|max:255',
            'limit' => 'nullable|integer|min:1|max:'.config('app.max_results'),
            'offset' => 'nullable|integer|min:0',
        ]);

        $groups = Group::withCount('users as users_count')
            ->orderBy('created_at', 'desc');

        if ($request->filled('search')) {
            $groups->TextSearch($request->get('search'));
        }

        $total = $groups->count();
        $limit = $request->filled('limit') ? max(1, min(config('app.max_results'), (int) $request->get('limit'))) : 25;
        $offset = $request->filled('offset') ? (int) $request->get('offset') : 0;

        $results = $groups->skip($offset)->take($limit)->get();

        $groupsData = $results->map(fn (Group $group): array => [
            'id' => $group->id,
            'name' => $group->name,
            'notes' => $group->notes,
            'users_count' => $group->users_count,
        ])->values()->all();

        return $this->structuredResponse(
            trans('mcp.list_groups', ['total' => $total, 'count' => count($groupsData)]),
            [
                'total' => $total,
                'offset' => $offset,
                'limit' => $limit,
                'groups' => $groupsData,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Keyword to search groups by name or notes'),
            'limit' => $schema->number()->description('Number of results to return (default: 25, max: '.config('app.max_results').')'),
            'offset' => $schema->number()->description('Number of results to skip for pagination (default: 0)'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->number()->description('Total number of matching groups')->required(),
            'offset' => $schema->number()->description('Current pagination offset')->required(),
            'limit' => $schema->number()->description('Results per page')->required(),
            'groups' => $schema->array()->description('List of groups')->required(),
        ];
    }
}
