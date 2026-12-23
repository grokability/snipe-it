<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\User;
use Carbon\Carbon;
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

#[Name('show_user')]
#[Title('Show User')]
#[Description('Look up a single Snipe-IT user by numeric ID, username, or email address')]
#[IsReadOnly]
class ShowUserTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Read)) {
            return $denied;
        }

        $request->validate([
            'id' => 'nullable|integer',
            'username' => 'nullable|string|max:191',
            'email' => 'nullable|string|max:191',
        ]);

        $with = ['companies', 'department', 'userloc', 'manager', 'groups'];

        if ($request->filled('id')) {
            $user = User::with($with)
                ->withCount(['assets as assets_count', 'licenses as licenses_count', 'accessories as accessories_count', 'consumables as consumables_count'])
                ->find($request->get('id'));
        } elseif ($request->filled('username')) {
            $user = User::where('username', $request->get('username'))->with($with)
                ->withCount(['assets as assets_count', 'licenses as licenses_count', 'accessories as accessories_count', 'consumables as consumables_count'])
                ->first();
        } elseif ($request->filled('email')) {
            $user = User::where('email', $request->get('email'))->with($with)
                ->withCount(['assets as assets_count', 'licenses as licenses_count', 'accessories as accessories_count', 'consumables as consumables_count'])
                ->first();
        } else {
            return Response::make(Response::error(trans('mcp.id_username_or_email_required')));
        }

        if (! $user || ! Gate::allows('view', $user)) {
            return Response::make(Response::error(trans('general.generic_model_not_found', ['model' => trans('general.user')])));
        }

        return $this->structuredResponse(
            trans('mcp.user_found', ['username' => $user->username]),
            [
                'id' => $user->id,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name,
                'username' => $user->username,
                'email' => $user->email,
                'employee_num' => $user->employee_num,
                'jobtitle' => $user->jobtitle,
                'phone' => $user->phone,
                'mobile' => $user->mobile,
                'companies' => $user->companies->map(fn ($c): array => ['id' => $c->id, 'name' => $c->name])->values()->all(),
                'department' => $user->department?->name,
                'department_id' => $user->department_id,
                'location' => $user->userloc?->name,
                'location_id' => $user->location_id,
                'manager' => $user->manager?->full_name,
                'manager_id' => $user->manager_id,
                'activated' => (bool) $user->activated,
                'notes' => $user->notes,
                // User::$start_date / $end_date are stored as Y-m-d strings
                // (date column, no model cast). Parse through Carbon so the
                // output stays Y-m-d even if a future model cast returns
                // Carbon instances directly.
                'start_date' => $user->start_date ? Carbon::parse($user->start_date)->toDateString() : null,
                'end_date' => $user->end_date ? Carbon::parse($user->end_date)->toDateString() : null,
                'vip' => (bool) $user->vip,
                'remote' => (bool) $user->remote,
                'website' => $user->website,
                'address' => $user->address,
                'city' => $user->city,
                'state' => $user->state,
                'country' => $user->country,
                'zip' => $user->zip,
                'assets_count' => $user->assets_count,
                'licenses_count' => $user->licenses_count,
                'accessories_count' => $user->accessories_count,
                'consumables_count' => $user->consumables_count,
                // last_login is stored as a datetime string on users. The
                // column has no Eloquent cast, so a non-null value comes
                // back as string and a direct ->toDateTimeString() call
                // fatals. Parse through Carbon the same way start_date /
                // end_date do above.
                'last_login' => $user->last_login ? Carbon::parse($user->last_login)->toDateTimeString() : null,
                'created_at' => $user->created_at?->toDateTimeString(),
                'updated_at' => $user->updated_at?->toDateTimeString(),
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric user ID'),
            'username' => $schema->string()->description('Username to look up'),
            'email' => $schema->string()->description('Email address to look up'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'id' => $schema->number()->description('Numeric user ID')->required(),
            'username' => $schema->string()->description('Username')->required(),
            'email' => $schema->string()->description('Email address')->nullable(),
            'first_name' => $schema->string()->description('First name')->nullable(),
            'last_name' => $schema->string()->description('Last name')->nullable(),
        ];
    }
}
