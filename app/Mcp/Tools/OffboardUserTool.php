<?php

namespace App\Mcp\Tools;

use App\Enums\McpScope;
use App\Events\CheckoutableCheckedIn;
use App\Mcp\Traits\SnipeMcpTool;
use App\Models\AccessoryCheckout;
use App\Models\Asset;
use App\Models\Company;
use App\Models\LicenseSeat;
use App\Models\Location;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsDestructive;
use RuntimeException;
use Throwable;

/**
 * Atomic offboarding for a single user. Preview the full blast radius
 * (assigned assets, accessories, license seats, users managed by this
 * user, locations managed by this user) and execute every step inside
 * one DB transaction, or just return the preview when dry_run is true.
 *
 * Default is dry_run=true. Callers must explicitly pass dry_run=false
 * to make any changes.
 *
 * Final step is a soft-delete on the user (sets deleted_at), not a
 * flip of the `activated` column. In Snipe-IT `activated` only means
 * "can log in through the web UI" and many installs never set it on
 * real users (orgs that only use the system for asset tracking and
 * never have end-users log in), so clearing it is a no-op for those
 * orgs and does not indicate "no longer with the company." Soft-delete
 * is the correct exit signal and removes the user from active lists
 * while preserving history.
 *
 * Per-item permission checks still apply. If the acting user lacks
 * checkin / update permission for any touched row, the whole
 * transaction rolls back rather than offboard partially.
 */
#[Name('offboard_user')]
#[Title('Offboard User')]
#[Description('Atomically offboard a user: preview or execute check-in of every assigned asset/accessory/license seat, clear manager references on dependent users and locations, and deactivate the account. Defaults to dry_run so no changes are made without explicit confirmation.')]
#[IsDestructive]
class OffboardUserTool extends Tool
{
    use SnipeMcpTool;

    public function handle(Request $request): ResponseFactory
    {
        if ($denied = $this->scopeDenied(McpScope::Checkout)) {
            return $denied;
        }

        $request->validate([
            'username' => 'nullable|string|max:191',
            'first_name' => 'nullable|string|max:191',
            'last_name' => 'nullable|string|max:191',
            'dry_run' => 'nullable|boolean',
            'note' => 'nullable|string|max:65535',
        ]);

        $dryRun = $request->boolean('dry_run', true);

        // Resolve the target user. Username wins when supplied because it
        // is unique. first_name + last_name is a convenience for the AI
        // when the human spoke a real name rather than an account id, but
        // may match multiple users: in that case return the ambiguous
        // match set so the AI can ask the human which one they meant.
        if ($request->filled('username')) {
            $matches = User::where('username', $request->get('username'))->get();
        } elseif ($request->filled('first_name') || $request->filled('last_name')) {
            $query = User::query();
            if ($request->filled('first_name')) {
                $query->where('first_name', $request->get('first_name'));
            }
            if ($request->filled('last_name')) {
                $query->where('last_name', $request->get('last_name'));
            }
            $matches = $query->get();
        } else {
            return Response::make(Response::error(trans('mcp.offboard_identifier_required')));
        }

        if ($matches->count() > 1) {
            return $this->structuredResponse(
                trans('mcp.offboard_ambiguous_user'),
                [
                    'success' => false,
                    'error' => 'ambiguous_user',
                    'message' => trans('mcp.offboard_ambiguous_user'),
                    'matches' => $matches->map(fn (User $u): array => [
                        'id' => $u->id,
                        'username' => $u->username,
                        'full_name' => $u->full_name,
                        'email' => $u->email,
                    ])->all(),
                ]
            );
        }

        $user = $matches->first();

        // Single error path for not-found and every denial case so the
        // response cannot be used to probe which usernames exist or
        // which ones belong to admins / superusers.
        if (! $user || ! Gate::allows('delete', $user) || ! Gate::allows('canEditAuthFields', $user)) {
            return Response::make(Response::error(trans('mcp.user_not_found')));
        }

        // Caller has the normal perms, so no information-disclosure risk
        // in telling them specifically that the demo lock is what's
        // blocking the offboard.
        if (! Gate::allows('editableOnDemo')) {
            return Response::make(Response::error(trans('general.feature_disabled')));
        }

        // Cross-company guard. The target user resolution + Gate check
        // above already blocks a non-superuser from offboarding a user
        // whose companies are entirely disjoint from the actor's, but a
        // user with pivot rows in BOTH the actor's companies AND
        // companies the actor cannot reach still slips through. Letting
        // the tool proceed would check in only the actor-visible items
        // via FMCS-scoped queries, then soft-delete the whole user and
        // leave the other companies' assignments pointing at a deleted
        // row. Refuse so a superuser can handle it.
        //
        // Reads the company_user pivot directly on both sides. Going
        // through $user->companies() would apply the companies-table
        // CompanyableScope and quietly hide the exact rows this guard
        // is trying to detect.
        if (Company::isFullMultipleCompanySupportEnabled() && ! auth()->user()->isSuperUser()) {
            $actorCompanyIds = DB::table('company_user')
                ->where('user_id', auth()->id())
                ->pluck('company_id')
                ->all();
            $targetCompanyIds = DB::table('company_user')
                ->where('user_id', $user->id)
                ->pluck('company_id')
                ->all();
            $unreachableCompanyIds = array_diff($targetCompanyIds, $actorCompanyIds);

            if (! empty($unreachableCompanyIds)) {
                return Response::make(Response::error(trans('mcp.offboard_cross_company_blocked', [
                    'username' => $user->username,
                ])));
            }
        }

        // Query Asset directly instead of via $user->assets() so the
        // collection is typed as Collection<int, Asset> for the
        // downstream loop. The relation method on User has no return
        // type and loses Asset narrowing.
        $assets = Asset::where('assigned_type', User::class)
            ->where('assigned_to', $user->id)
            ->withTrashed()
            ->orderBy('id')
            ->get();
        $accessoryCheckouts = AccessoryCheckout::with('accessory')
            ->where('assigned_type', User::class)
            ->where('assigned_to', $user->id)
            ->get();
        $licenseSeats = LicenseSeat::with('license')->where('assigned_to', $user->id)->get();
        $managedUsers = User::where('manager_id', $user->id)->get();
        $managedLocations = Location::where('manager_id', $user->id)->get();

        $preview = [
            'user' => [
                'id' => $user->id,
                'username' => $user->username,
                'full_name' => $user->full_name,
            ],
            'assets_to_checkin' => $assets->map(fn (Asset $a): array => [
                'id' => $a->id,
                'asset_tag' => $a->asset_tag,
                'name' => $a->name,
            ])->all(),
            'accessory_checkouts_to_return' => $accessoryCheckouts->map(fn (AccessoryCheckout $c): array => [
                'checkout_id' => $c->id,
                'accessory_id' => $c->accessory_id,
                'accessory_name' => $c->accessory?->name,
            ])->all(),
            'license_seats_to_release' => $licenseSeats->map(fn (LicenseSeat $s): array => [
                'seat_id' => $s->id,
                'license_id' => $s->license_id,
                'license_name' => $s->license?->name,
            ])->all(),
            'managed_users_to_unparent' => $managedUsers->map(fn (User $u): array => [
                'id' => $u->id,
                'username' => $u->username,
            ])->all(),
            'managed_locations_to_unparent' => $managedLocations->map(fn (Location $l): array => [
                'id' => $l->id,
                'name' => $l->name,
            ])->all(),
            'will_soft_delete_user' => true,
        ];

        if ($dryRun) {
            return $this->structuredResponse(
                trans('mcp.offboard_dry_run_summary', [
                    'username' => $user->username,
                    'assets' => count($preview['assets_to_checkin']),
                    'accessories' => count($preview['accessory_checkouts_to_return']),
                    'seats' => count($preview['license_seats_to_release']),
                ]),
                [
                    'success' => true,
                    'dry_run' => true,
                    'message' => trans('mcp.offboard_dry_run_message'),
                    'preview' => $preview,
                ]
            );
        }

        $note = $request->get('note');
        $actor = auth()->user();
        $failures = [];

        try {
            DB::transaction(function () use ($assets, $accessoryCheckouts, $licenseSeats, $managedUsers, $managedLocations, $user, $note, $actor, &$failures): void {
                foreach ($assets as $previewed) {
                    // Re-fetch under a row lock inside the outer
                    // transaction so a concurrent transfer can't move
                    // the asset to another user between our preview and
                    // our check-in. Rows that have moved are silently
                    // skipped.
                    $asset = Asset::whereKey($previewed->id)->withTrashed()->lockForUpdate()->first();
                    if (! $asset || (int) $asset->assigned_to !== $user->id || $asset->assigned_type !== User::class) {
                        continue;
                    }
                    if (! Gate::allows('checkin', $asset)) {
                        $failures[] = "asset {$asset->asset_tag}: permission denied";

                        continue;
                    }
                    if (! $asset->checkIn($actor, $note)) {
                        $failures[] = "asset {$asset->asset_tag}: checkin failed";
                    }
                }

                foreach ($accessoryCheckouts as $previewed) {
                    $checkout = AccessoryCheckout::with('accessory')
                        ->whereKey($previewed->id)
                        ->lockForUpdate()
                        ->first();
                    if (! $checkout || (int) $checkout->assigned_to !== $user->id || $checkout->assigned_type !== User::class) {
                        continue;
                    }
                    $accessory = $checkout->accessory;
                    if (! $accessory || ! Gate::allows('checkin', $accessory)) {
                        $failures[] = "accessory checkout {$checkout->id}: permission denied";

                        continue;
                    }
                    if (! $checkout->delete()) {
                        $failures[] = "accessory checkout {$checkout->id}: delete failed";

                        continue;
                    }
                    event(new CheckoutableCheckedIn($accessory, $user, $actor, $note));
                }

                foreach ($licenseSeats as $previewed) {
                    $seat = LicenseSeat::with('license')
                        ->whereKey($previewed->id)
                        ->lockForUpdate()
                        ->first();
                    if (! $seat || (int) $seat->assigned_to !== $user->id) {
                        continue;
                    }
                    $license = $seat->license;
                    if (! $license || ! Gate::allows('checkin', $license)) {
                        $failures[] = "license seat {$seat->id}: permission denied";

                        continue;
                    }
                    $seat->assigned_to = null;
                    if (! $seat->save()) {
                        $failures[] = "license seat {$seat->id}: release failed";

                        continue;
                    }
                    event(new CheckoutableCheckedIn($seat, $user, $actor, $note));
                }

                // Per-row saves instead of a bulk mass-update so model
                // events (Loggable updated action log, observers) fire
                // for each manager_id change and the audit trail reflects
                // what actually happened to each row. Re-fetch under the
                // lock in case another transaction already nulled the
                // pointer or pointed it elsewhere between preview and
                // commit.
                foreach ($managedUsers as $previewed) {
                    $managed = User::whereKey($previewed->id)->lockForUpdate()->first();
                    if (! $managed || (int) $managed->manager_id !== $user->id) {
                        continue;
                    }
                    $managed->manager_id = null;
                    if (! $managed->save()) {
                        $failures[] = "managed user {$managed->id}: manager cleanup failed";
                    }
                }

                foreach ($managedLocations as $previewed) {
                    $managed = Location::whereKey($previewed->id)->lockForUpdate()->first();
                    if (! $managed || (int) $managed->manager_id !== $user->id) {
                        continue;
                    }
                    $managed->manager_id = null;
                    if (! $managed->save()) {
                        $failures[] = "managed location {$managed->id}: manager cleanup failed";
                    }
                }

                if (! $user->delete()) {
                    $failures[] = 'user soft-delete failed';
                }

                if (! empty($failures)) {
                    throw new RuntimeException('offboard partial failure');
                }
            });
        } catch (Throwable $e) {
            return Response::make(Response::error(trans('mcp.offboard_failed', [
                'failures' => implode('; ', $failures ?: [$e->getMessage()]),
            ])));
        }

        return $this->structuredResponse(
            trans('mcp.offboard_completed_summary', [
                'username' => $user->username,
                'assets' => count($preview['assets_to_checkin']),
                'accessories' => count($preview['accessory_checkouts_to_return']),
                'seats' => count($preview['license_seats_to_release']),
            ]),
            [
                'success' => true,
                'dry_run' => false,
                'message' => trans('mcp.offboard_completed_message', ['username' => $user->username]),
                'executed' => $preview,
            ]
        );
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'username' => $schema->string()->description('Username of the employee to offboard. Preferred because it is unique. One of username or first_name+last_name is required.'),
            'first_name' => $schema->string()->description('First name. Combine with last_name when username is not known. If multiple users match, the tool returns the match set for the caller to disambiguate.'),
            'last_name' => $schema->string()->description('Last name. See first_name for disambiguation rules.'),
            'dry_run' => $schema->boolean()->description('When true (default) return the preview without making changes. Set false to execute.'),
            'note' => $schema->string()->description('Optional note recorded on each asset checkin'),
        ];
    }

    public function outputSchema(JsonSchema $schema): array
    {
        return [
            'success' => $schema->boolean()->description('True if the (dry-run preview or actual) offboarding reported no errors'),
            'dry_run' => $schema->boolean()->description('Whether this response was a preview (true) or an actual execution (false)'),
            'message' => $schema->string()->description('Human-readable result message')->required(),
            'preview' => $schema->object()->description('Structured preview of what would change (present when dry_run=true)')->nullable(),
            'executed' => $schema->object()->description('Structured record of what did change (present when dry_run=false)')->nullable(),
        ];
    }
}
