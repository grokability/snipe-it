<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Http\Requests\UserIndexRequest;
use App\Mcp\Traits\ResolvesForeignKeyByName;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Company;
use App\Models\Department;
use App\Models\Location;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('list_users')]
#[Title('List Users')]
#[Description('Search and list Snipe-IT users with optional filtering by keyword, company, department, and location')]
#[IsReadOnly]
class ListUsersTool extends Tool
{
    use ResolvesForeignKeyByName;
    use SnipeMcpTool;

    /**
     * @var list<array{0: string, 1: string, 2: class-string<\Illuminate\Database\Eloquent\Model>}>
     */
    protected array $foreignKeys = [
        ['department_id', 'department_name', Department::class],
        ['location_id', 'location_name', Location::class],
    ];

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Read)) {
            return $denied;
        }

        if (! Gate::allows('index', User::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        // Shared filter rules live on UserIndexRequest::rulesArray()
        // so any future rule change stays in sync for both the MCP tool
        // and the HTTP API endpoint once it adopts the FormRequest.
        // MCP-specific pagination stays inline.
        try {
            $request->validate(array_merge(UserIndexRequest::rulesArray(), [
                'created_before' => 'nullable|date',
                'created_after' => 'nullable|date',
                'limit' => 'nullable|integer|min:1|max:'.config('app.max_results'),
                'offset' => 'nullable|integer|min:0',
            ]));
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        // Resolve *_name filters to IDs and merge back onto the request
        // so the existing filled() reads below keep working unchanged.
        $resolvedFks = $this->resolveForeignKeys($request);
        $request->merge($resolvedFks);

        $users = User::with('companies', 'department', 'userloc', 'manager')
            ->withCount([
                'assets as assets_count',
                'licenses as licenses_count',
                'accessories as accessories_count',
                'consumables as consumables_count',
            ]);

        if ($request->boolean('only_deleted')) {
            $users->onlyTrashed();
        } elseif ($request->boolean('include_deleted')) {
            $users->withTrashed();
        }

        // filter wins when both are present, matching the HTTP API contract.
        if ($request->filled('filter')) {
            $users->TextSearch($request->get('filter'));
        } elseif ($request->filled('search')) {
            $users->TextSearch($request->get('search'));
        }

        if ($request->has('company_ids')) {
            // Company membership for users lives on the company_user
            // pivot after the parent-company refactor. Filter via the
            // pivot: return users who belong to ANY of the requested
            // companies. Accepts a plural list so callers can filter
            // across multiple companies in one call.
            $companyIds = array_values(array_filter(array_map(
                'intval',
                (array) $request->get('company_ids'),
            )));
            if ($companyIds !== []) {
                $users->whereHas('companies', fn ($q) => $q->whereIn('companies.id', $companyIds));
            }
        }

        if ($request->filled('department_id')) {
            $users->where('users.department_id', '=', $request->get('department_id'));
        }

        if ($request->filled('location_id')) {
            $users->where('users.location_id', '=', $request->get('location_id'));
        }

        if ($request->has('activated')) {
            $users->where('users.activated', '=', $request->get('activated'));
        }

        if ($request->filled('created_before')) {
            $users->where('users.created_at', '<=', $request->get('created_before'));
        }

        if ($request->filled('created_after')) {
            $users->where('users.created_at', '>=', $request->get('created_after'));
        }

        $users->orderBy('users.last_name', 'asc')->orderBy('users.first_name', 'asc');

        $total = $users->count();
        $limit = $request->filled('limit') ? max(1, min(config('app.max_results'), (int) $request->get('limit'))) : 25;
        $offset = $request->filled('offset') ? (int) $request->get('offset') : 0;

        $results = $users->skip($offset)->take($limit)->get();

        $usersData = $results->map(fn (User $user): array => [
            'id' => $user->id,
            'first_name' => $user->first_name,
            'last_name' => $user->last_name,
            'username' => $user->username,
            'email' => $user->email,
            'employee_num' => $user->employee_num,
            'jobtitle' => $user->jobtitle,
            // User-to-company membership lives entirely on the
            // company_user pivot after the parent-company refactor.
            // The pivot is the only authoritative source. Return the
            // full list of ids plus name-and-id pairs for display.
            'company_ids' => $user->companies->pluck('id')->all(),
            'companies' => $user->companies->map(fn ($c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
            'department' => $user->department?->name,
            'department_id' => $user->department_id,
            'location' => $user->userloc?->name,
            'location_id' => $user->location_id,
            'manager' => $user->manager?->full_name,
            'manager_id' => $user->manager_id,
            'activated' => (bool) $user->activated,
            'deleted_at' => optional($user->deleted_at)->toDateTimeString(),
            'last_login' => optional($user->last_login)->toDateTimeString(),
            'start_date' => $user->start_date,
            'end_date' => $user->end_date,
            'assets_count' => $user->assets_count,
            'licenses_count' => $user->licenses_count,
            'accessories_count' => $user->accessories_count,
            'consumables_count' => $user->consumables_count,
            'notes' => $user->notes,
        ])->values()->all();

        return $this->structuredResponse(
            trans('mcp.list_users', ['total' => $total, 'count' => count($usersData)]),
            [
                'total' => $total,
                'offset' => $offset,
                'limit' => $limit,
                'users' => $usersData,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'search' => $schema->string()->description('Free-text keyword to search across name, username, email, and employee number. Mutually exclusive with filter: when both are supplied, filter wins.'),
            'filter' => $schema->object()->description('Structured advanced-search filter payload. Same shape the UI Advanced Search modal posts. Supports date ranges ("start - end"), enum lists, and any column listed in User searchable fields.'),
            'company_ids' => $schema->array()->description('Filter users by one or more company IDs. Returns users who belong to ANY of the given companies through the company_user pivot. Example: [1, 3]'),
            'department_id' => $schema->number()->description('Filter by department ID. Alternative: department_name.'),
            'department_name' => $schema->string()->description('Filter by department name. Resolved to an ID server-side.'),
            'location_id' => $schema->number()->description('Filter by location ID. Alternative: location_name.'),
            'location_name' => $schema->string()->description('Filter by location name. Resolved to an ID server-side.'),
            'activated' => $schema->boolean()->description('Filter by the `activated` login-access flag. Note: many orgs never set this on real users (asset tracking only), so this is not a reliable "still with the company" signal. Use include_deleted / only_deleted for that.'),
            'include_deleted' => $schema->boolean()->description('When true, include soft-deleted users in the results (default: false)'),
            'only_deleted' => $schema->boolean()->description('When true, return ONLY soft-deleted users. Takes precedence over include_deleted.'),
            'created_before' => $schema->string()->description('Only return records created on or before this date (YYYY-MM-DD).'),
            'created_after' => $schema->string()->description('Only return records created on or after this date (YYYY-MM-DD).'),
            'limit' => $schema->number()->description('Number of results to return (default: 25, max: '.config('app.max_results').')'),
            'offset' => $schema->number()->description('Number of results to skip for pagination (default: 0)'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'total' => $schema->number()->description('Total number of matching users')->required(),
            'offset' => $schema->number()->description('Current pagination offset')->required(),
            'limit' => $schema->number()->description('Results per page')->required(),
            'users' => $schema->array()->description('Matched user rows including activated, deleted_at, last_login, and child-item counts (assets, licenses, accessories, consumables).'),
        ];
    }
}
