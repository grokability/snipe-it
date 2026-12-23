<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\ResolvesForeignKeyByName;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\Company;
use App\Models\Department;
use App\Models\Group;
use App\Models\Location;
use App\Models\User;
use App\Services\UserCompanyAssignmentGuard;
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
use Laravel\Mcp\Server\Tools\Annotations\IsIdempotent;

#[Name('update_user')]
#[Title('Update User')]
#[Description('Update fields on a Snipe-IT user identified by numeric ID, username, or email address')]
#[IsIdempotent]
class UpdateUserTool extends Tool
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

        try {
            $request->validate([
                'id' => 'nullable|integer',
                'username' => 'nullable|string|max:191',
                'email' => 'nullable|string|max:191',
            ]);
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        $user = $this->resolveUser($request);

        if (! $user || ! Gate::allows('update', $user)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.user')])));
        }

        // Gate auth-field edits BEFORE building input, so an attempt to
        // change any User::GATED_AUTH_FIELDS without permission fails
        // cleanly rather than silently dropping (or worse, persisting)
        // the field. Keep the MCP-side aliases that map to gated keys
        // (new_username -> username, new_email -> email) in sync. Compose
        // canEditAuthFields with editableOnDemo the same way the REST
        // path does so the demo lock applies regardless of surface. Split
        // the error paths so a caller who would normally be allowed sees
        // the demo-specific message rather than a generic permission
        // denial.
        $canEditAuthFields = Gate::allows('canEditAuthFields', $user);
        $editableOnDemo = Gate::allows('editableOnDemo');
        $gatedAliases = ['new_username', 'new_email'];
        $wantsAuthEdit = count(array_intersect(User::GATED_AUTH_FIELDS, array_keys($request->all()))) > 0
            || collect($gatedAliases)->contains(fn ($alias) => $request->filled($alias));

        if ($wantsAuthEdit && ! $canEditAuthFields) {
            return Response::make(Response::error(trans('mcp.cannot_edit_auth_fields')));
        }

        if ($wantsAuthEdit && ! $editableOnDemo) {
            return Response::make(Response::error(trans('admin/users/table.lock_passwords')));
        }

        $resolvedFks = $this->resolveForeignKeys($request);

        // Map aliases (new_username -> username, new_email -> email) and
        // strip the lookup fields so they don't get validated as updates.
        $input = array_merge($request->all(), $resolvedFks);
        unset($input['new_username'], $input['new_email'], $input['username'], $input['email']);
        if ($request->filled('new_username')) {
            $input['username'] = $request->get('new_username');
        }
        if ($request->filled('new_email')) {
            $input['email'] = $request->get('new_email');
        }

        // Intersect with model rules so partial updates only validate
        // what the caller actually sent. Watson's getPreparedRules
        // injects the user's id for unique_undeleted so the user can
        // keep their own username / email through the update.
        $rules = array_intersect_key($user->getPreparedRules(), $input);
        try {
            $validated = Validator::make($input, $rules)->validate();
        } catch (ValidationException $e) {
            return Response::make(Response::error($e->validator->errors()->first()));
        }

        // Hash the validated plaintext password before fill. Everything
        // else in $validated flows straight through.
        if (isset($validated['password'])) {
            $validated['password'] = bcrypt($validated['password']);
        }

        $user->fill(array_merge($input, $validated));

        // Resolve requested company membership. User-to-company
        // membership lives on the company_user pivot, and the MCP
        // surface only exposes the plural company_ids payload.
        // Every requested id must be in the actor's permitted set or the whole update is
        // rejected pre-save.
        $permittedReplacementIds = null;

        if ($request->has('company_ids')) {
            $requestedCompanyIds = array_values(array_filter(array_map(
                'intval',
                (array) $request->get('company_ids'),
            )));
            $permittedCompanyIds = Company::getIdsForCurrentUser($requestedCompanyIds);

            if (count($requestedCompanyIds) !== count($permittedCompanyIds)) {
                return Response::make(Response::error(trans('admin/users/message.error.company_not_permitted')));
            }

            // Floater-promotion gate via the central guard service so
            // this path stays in lock-step with the web, REST, and
            // CreateUserTool equivalents. The sync method on User also
            // asserts as a backstop, but calling the guard here lets us
            // surface the specific translation key in the response.
            $reason = UserCompanyAssignmentGuard::reasonCannotAssign(auth()->user(), $permittedCompanyIds);
            if ($reason !== null) {
                return Response::make(Response::error(trans($reason, ['attribute' => trans('general.company')])));
            }

            $permittedReplacementIds = $permittedCompanyIds;
        }

        // Group sync requires superuser. If the caller asked for it but
        // is not one, surface a warning in the response instead of
        // failing the whole update, matching Api\UsersController::update
        // which silently skips the group sync on non-superusers.
        $groupSyncSkippedReason = null;
        if ($request->filled('group_ids') && ! auth()->user()->isSuperUser()) {
            $groupSyncSkippedReason = trans('mcp.superadmin_required_for_groups');
        }

        $saveFailed = false;
        $errorMessage = null;
        $groupIds = null;

        DB::transaction(function () use (
            $user,
            $request,
            $permittedReplacementIds,
            $groupSyncSkippedReason,
            &$saveFailed,
            &$errorMessage,
            &$groupIds,
        ): void {
            if (! $user->save()) {
                $saveFailed = true;
                $errorMessage = $user->getErrors()->first();

                return;
            }

            if ($permittedReplacementIds !== null) {
                $user->syncCompaniesPreservingInvisibleTo(auth()->user(), $permittedReplacementIds);
            }

            if ($request->filled('group_ids') && $groupSyncSkippedReason === null) {
                $groupIds = Group::whereIn('id', $request->get('group_ids'))->pluck('id')->all();
                $user->groups()->sync($groupIds);
            }
        });

        if ($saveFailed) {
            return Response::make(Response::error(trans('mcp.update_failed', ['error' => $errorMessage])));
        }

        $message = trans('mcp.user_updated', ['username' => $user->username]);
        $warnings = [];
        if ($groupSyncSkippedReason !== null) {
            $warnings[] = $groupSyncSkippedReason;
            $message .= ' '.$groupSyncSkippedReason;
        }

        $content = [
            'success' => true,
            'message' => $message,
            'id' => $user->id,
            'username' => $user->username,
            'email' => $user->email,
        ];
        if ($groupIds !== null) {
            $content['group_ids'] = $groupIds;
        }
        if ($warnings !== []) {
            $content['warnings'] = $warnings;
        }

        return $this->structuredResponse($message, $content);
    }

    private function resolveUser(Request $request): ?User
    {
        if ($request->filled('id')) {
            return User::find($request->get('id'));
        }
        if ($request->filled('username')) {
            return User::where('username', $request->get('username'))->first();
        }
        if ($request->filled('email')) {
            return User::where('email', $request->get('email'))->first();
        }

        return null;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric user ID to identify the user'),
            'username' => $schema->string()->description('Username to identify the user'),
            'email' => $schema->string()->description('Email address to identify the user'),
            'new_username' => $schema->string()->description('New username (renames the username itself)'),
            'new_email' => $schema->string()->description('New email address'),
            'first_name' => $schema->string()->description('First name'),
            'last_name' => $schema->string()->description('Last name'),
            'password' => $schema->string()->description('New password (min 8 characters)'),
            'employee_num' => $schema->string()->description('Employee number'),
            'jobtitle' => $schema->string()->description('Job title'),
            'phone' => $schema->string()->description('Phone number'),
            'mobile' => $schema->string()->description('Mobile number'),
            'company_ids' => $schema->array()->description('Array of Company IDs that the user should belong to AFTER this update. Full replacement sync. Memberships in companies the acting user cannot see are preserved. Example: [1, 3]'),
            'department_id' => $schema->number()->description('Department ID. Alternative: department_name.'),
            'department_name' => $schema->string()->description('Department name. Resolved to an ID server-side.'),
            'location_id' => $schema->number()->description('Location ID. Alternative: location_name.'),
            'location_name' => $schema->string()->description('Location name. Resolved to an ID server-side.'),
            'manager_id' => $schema->number()->description('Manager user ID'),
            'activated' => $schema->boolean()->description('Whether the account is active'),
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
            'group_ids' => $schema->array()->description('Array of permission group IDs to assign (requires superadmin). Replaces all existing group memberships. Example: [1, 3]'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the update succeeded'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'id' => $schema->number()->description('Numeric ID of the updated user'),
            'username' => $schema->string()->description('Username of the updated user'),
            'email' => $schema->string()->description('Email of the updated user')->nullable(),
        ];
    }
}
