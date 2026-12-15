<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\ResolvesForeignKeyByName;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Company;
use App\Models\Department;
use App\Models\Group;
use App\Models\Location;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;

#[Name('create_user')]
#[Title('Create User')]
#[Description('Create a new Snipe-IT user account')]
class CreateUserTool extends Tool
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
        if ($denied = $this->scopeDenied(McpScope::Write)) {
            return $denied;
        }

        if (! Gate::allows('create', User::class)) {
            return Response::make(Response::error(trans('mcp.unauthorized')));
        }

        if (User::where('username', $request->get('username'))->exists()) {
            return Response::make(Response::error(trans('mcp.username_taken', ['username' => $request->get('username')])));
        }

        // Resolve name-based FK inputs to numeric IDs before validation
        // so the downstream rules + fill see a consistent shape.
        // Lookups run through the model's normal global scopes, so a
        // non-superuser in a locked-down FMCS install gets a not-found
        // error for a name that only exists in a tenant they cannot
        // see, matching the UI's "that record does not exist" posture.
        $resolvedFks = $this->resolveForeignKeys($request);

        $user = new User;

        // User's $rules marks password as required|min:8. The MCP tool
        // allows callers to omit password (account gets the noPassword
        // sentinel so it still passes model validation on save). Pre-
        // populate password in $input so Validator::make catches short
        // plaintexts before we hash, then overwrite the validated value
        // with the bcrypt hash after validation passes.
        $input = array_merge($request->all(), $resolvedFks);
        if (! $request->filled('password')) {
            $input['password'] = $user->noPassword();
        }

        try {
            $validated = Validator::make($input, $user->getPreparedRules())->validate();
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        // Resolve the requested company memberships before save. The
        // user-to-company relationship lives on the company_user pivot,
        // so the MCP surface only exposes the plural company_ids payload.
        $requestedCompanyIds = [];
        if ($request->has('company_ids')) {
            $requestedCompanyIds = array_values(array_filter(array_map(
                'intval',
                (array) $request->get('company_ids'),
            )));
        }
        $permittedCompanyIds = Company::getIdsForCurrentUser($requestedCompanyIds);

        if (count($requestedCompanyIds) !== count($permittedCompanyIds)) {
            return Response::make(Response::error(trans('admin/users/message.error.company_not_permitted')));
        }

        // Mirror SaveUserRequest::withValidator floater gates so an MCP
        // caller cannot mint an uncompanied account the REST and web paths
        // would refuse. #19192 covers strict FMCS, #19200 covers floater-
        // grant under null_company_is_floater.
        if (empty($permittedCompanyIds)) {
            $settings = Setting::getSettings();
            $actor = auth()->user();
            $creatorIsSuper = (bool) $actor?->isSuperUser();
            $creatorHasCompanies = (bool) $actor?->companies()->exists();
            $strictFmcs = $settings->full_multiple_companies_support && ! $settings->null_company_is_floater;

            if ($strictFmcs && ! $creatorIsSuper && $creatorHasCompanies) {
                return Response::make(Response::error(trans('validation.fmcs_company', ['attribute' => trans('general.company')])));
            }

            if (! $actor?->canGrantFloaterStatus()) {
                return Response::make(Response::error(trans('admin/users/general.cannot_make_floater')));
            }
        }

        // Validate the group-ids payload up front so the transaction below
        // is a straight-line succeed-or-rollback instead of needing to
        // unwind an already-saved user record.
        if ($request->filled('group_ids') && ! auth()->user()->isSuperUser()) {
            return Response::make(Response::error(trans('mcp.superadmin_required_for_groups')));
        }

        if ($request->filled('password')) {
            $validated['password'] = bcrypt($validated['password']);
        }

        $user->fill(array_merge($input, $validated));
        $user->activated = $request->filled('activated') ? (int) $request->boolean('activated') : 1;
        $user->created_by = auth()->id();

        $saveFailed = false;
        $errorMessage = null;
        $groupIds = [];

        DB::transaction(function () use (
            $user,
            $request,
            $permittedCompanyIds,
            &$saveFailed,
            &$errorMessage,
            &$groupIds
        ) {
            if (! $user->save()) {
                $saveFailed = true;
                $errorMessage = $user->getErrors()->first();

                return;
            }

            $user->syncCompaniesWithLogging($permittedCompanyIds);

            if ($request->filled('group_ids')) {
                $groupIds = Group::whereIn('id', $request->get('group_ids'))->pluck('id')->all();
                $user->groups()->sync($groupIds);
            }
        });

        if ($saveFailed) {
            return Response::make(Response::error(trans('mcp.create_failed', ['error' => $errorMessage])));
        }

        return $this->structuredResponse(
            trans('mcp.user_created', ['username' => $user->username]),
            [
                'success' => true,
                'message' => trans('mcp.user_created', ['username' => $user->username]),
                'id' => $user->id,
                'username' => $user->username,
                'email' => $user->email,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'group_ids' => $groupIds,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'first_name' => $schema->string()->description('First name (required)'),
            'last_name' => $schema->string()->description('Last name'),
            'username' => $schema->string()->description('Username (required, must be unique)'),
            'email' => $schema->string()->description('Email address'),
            'password' => $schema->string()->description('Password (min 8 characters; if omitted, account will have no password set)'),
            'employee_num' => $schema->string()->description('Employee number'),
            'jobtitle' => $schema->string()->description('Job title'),
            'phone' => $schema->string()->description('Phone number'),
            'mobile' => $schema->string()->description('Mobile number'),
            'company_ids' => $schema->array()->description('Array of Company IDs the new user should belong to. Defaults to the authenticated user\'s companies. Example: [1, 3]'),
            'department_id' => $schema->number()->description('Department ID. Alternative: department_name.'),
            'department_name' => $schema->string()->description('Department name. Resolved to an ID server-side.'),
            'location_id' => $schema->number()->description('Location ID. Alternative: location_name.'),
            'location_name' => $schema->string()->description('Location name. Resolved to an ID server-side.'),
            'manager_id' => $schema->number()->description('Manager user ID'),
            'activated' => $schema->boolean()->description('Whether the account is active (default: true)'),
            'notes' => $schema->string()->description('Notes'),
            'start_date' => $schema->string()->description('Employment start date (YYYY-MM-DD)'),
            'end_date' => $schema->string()->description('Employment end date (YYYY-MM-DD)'),
            'vip' => $schema->boolean()->description('Mark user as VIP'),
            'remote' => $schema->boolean()->description('Mark user as remote'),
            'website' => $schema->string()->description('Website URL'),
            'address' => $schema->string()->description('Street address'),
            'city' => $schema->string()->description('City'),
            'state' => $schema->string()->description('State/province'),
            'country' => $schema->string()->description('Country'),
            'zip' => $schema->string()->description('Postal/ZIP code'),
            'group_ids' => $schema->array()->description('Array of permission group IDs to assign (requires superadmin). Example: [1, 3]'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the user was created'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'id' => $schema->number()->description('Numeric ID of the new user'),
            'username' => $schema->string()->description('Username of the new user'),
            'email' => $schema->string()->description('Email of the new user')->nullable(),
            'first_name' => $schema->string()->description('First name'),
            'last_name' => $schema->string()->description('Last name')->nullable(),
        ];
    }
}
