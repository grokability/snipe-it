<?php

namespace Tests\Feature\Users;

use App\Actions\Users\MergeUsersAction;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\CalendarEvent;
use App\Models\CheckoutRequest;
use App\Models\Company;
use App\Models\Location;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use InvalidArgumentException;
use RuntimeException;

test('a merge records matching source and survivor entries with retirement on the source', function () {
    app()->setLocale('en-US');
    $admin = User::factory()->superuser()->create();
    $source = User::factory()->create();
    $target = User::factory()->create();
    $this->actingAs($admin);

    $log = MergeUsersAction::run(target: $target, source: $source);

    expect($source->fresh()->trashed())->toBeTrue()
        ->and($target->fresh()->trashed())->toBeFalse()
        ->and($log->action_type)->toBe('merged')
        ->and($log->item_id)->toBe($source->id)
        ->and($log->target_id)->toBe($target->id)
        ->and($log->created_by)->toBe($admin->id)
        ->and($log->note)->toBe("Merged this user (ID {$source->id} - {$source->username}) into user ID {$target->id} ({$target->username}) ")
        ->and(json_decode($log->log_meta, true))->toBe([
            'deleted_at' => ['old' => null, 'new' => $source->fresh()->getRawOriginal('deleted_at')],
        ]);
    expect(Actionlog::where('item_type', User::class)->where('item_id', $source->id)
        ->whereIn('action_type', ['merged', 'delete', 'update'])->pluck('id')->all())->toBe([$log->id]);

    $survivorLog = Actionlog::where('item_type', User::class)->where('item_id', $target->id)
        ->where('action_type', 'merged')->sole();
    expect($survivorLog->target_type)->toBe(User::class)
        ->and($survivorLog->target_id)->toBe($source->id)
        ->and($survivorLog->created_by)->toBe($admin->id)
        ->and($survivorLog->note)->toBe("Merged user ID {$source->id} ({$source->username}) into this user (ID {$target->id} - {$target->username})")
        ->and(json_decode($survivorLog->log_meta, true))->toBe([]);
    $expectedIds = [$log->id, $survivorLog->id];
    foreach ([$source, $target] as $user) {
        expect($user->historyIncludingAsTarget()->where('action_type', 'merged')->pluck('id')->all())->toEqualCanonicalizing($expectedIds);
        $rows = $this->actingAsForApi($admin)->getJson(route('api.users.history', $user))
            ->assertOk()->json('rows');
        expect(collect($rows)->where('action_type', 'merged')->pluck('id')->all())->toEqualCanonicalizing($expectedIds);
    }
});

test('merging preserves the destination credentials and permissions', function () {
    $source = User::factory()->superuser()->create();
    $target = User::factory()->create([
        'remember_token' => 'target-token',
        'two_factor_secret' => 'target-secret',
    ]);
    $fields = ['username', 'email', 'password', 'permissions', 'remember_token', 'two_factor_secret'];
    $before = array_intersect_key($target->getRawOriginal(), array_flip($fields));

    MergeUsersAction::run($target, $source);

    expect(array_intersect_key($target->fresh()->getRawOriginal(), array_flip($fields)))->toBe($before);
});

test('merging retains the company membership union without duplicate pivot rows', function () {
    $this->settings->enableMultipleFullCompanySupport();
    $admin = User::factory()->superuser()->create();
    $this->actingAs($admin);
    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $source = User::factory()->forCompany($companyA)->create();
    $source->companies()->attach($companyB);
    $target = User::factory()->forCompany($companyB)->create();

    MergeUsersAction::run($target, $source);

    expect($target->companies()->orderBy('companies.id')->pluck('companies.id')->all())->toBe([$companyA->id, $companyB->id])
        ->and(DB::table('company_user')->where('user_id', $target->id)->count())->toBe(2)
        ->and((int) $target->fresh()->legacy_company_id)->toBe($companyA->id);
});

test('scoped merge does not inherit foreign memberships from a shared source', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $admin = User::factory()->deleteUsers()->forCompany($companyA)->create();
    $source = User::factory()->forCompany($companyA)->create();
    $source->companies()->attach($companyB);
    $target = User::factory()->forCompany($companyA)->create();
    $this->actingAs($admin);

    MergeUsersAction::run($target, $source);

    expect(DB::table('company_user')->where('user_id', $target->id)->pluck('company_id')->all())->toBe([$companyA->id]);
});

test('managed users and locations follow the surviving user without self management', function () {
    $source = User::factory()->create();
    $target = User::factory()->create(['manager_id' => $source->id]);
    $report = User::factory()->create(['manager_id' => $source->id]);
    $location = Location::factory()->create(['manager_id' => $source->id]);

    MergeUsersAction::run($target, $source);

    expect((int) $report->fresh()->manager_id)->toBe($target->id)
        ->and((int) $location->fresh()->manager_id)->toBe($target->id)
        ->and($target->fresh()->manager_id)->toBeNull();
});

test('source deletion still cleans up its calendar events', function () {
    $source = User::factory()->create(['start_date' => '2025-01-02']);
    $target = User::factory()->create();
    $source->forceSyncCalendarEvents();
    $events = CalendarEvent::where('source_type', User::class)->where('source_id', $source->id)->get();
    expect($events)->not->toBeEmpty();

    MergeUsersAction::run($target, $source);

    expect(CalendarEvent::whereIn('id', $events->modelKeys())->count())->toBe(0);
});

test('accessory reassignments do not alter asset checkouts with the same numeric target id', function () {
    $source = User::factory()->create();
    $target = User::factory()->create();
    $asset = Asset::factory()->create(['id' => $source->id]);
    $accessory = Accessory::factory()->checkedOutToUser($source)->create();
    $otherCheckout = AccessoryCheckout::create([
        'accessory_id' => $accessory->id,
        'assigned_to' => $asset->id,
        'assigned_type' => Asset::class,
    ]);

    MergeUsersAction::run($target, $source);

    expect($target->accessories()->pluck('accessories.id')->all())->toBe([$accessory->id])
        ->and((int) $otherCheckout->fresh()->assigned_to)->toBe($asset->id)
        ->and($otherCheckout->fresh()->assigned_type)->toBe(Asset::class);
});

test('a merge log failure rolls back both records and all transferred data', function (string $side) {
    $source = User::factory()->create();
    $target = User::factory()->create();
    $company = Company::factory()->create();
    $source->companies()->attach($company);
    $asset = Asset::factory()->assignedToUser($source)->create();
    $history = Actionlog::factory()->userUpdated()->create(['item_id' => $source->id, 'target_id' => $source->id]);
    $failingId = $side === 'source' ? $source->id : $target->id;
    $previousMergeCount = $side === 'source' ? 1 : 0;
    Event::listen('eloquent.saving: '.Actionlog::class, static function (Actionlog $log) use ($failingId, $previousMergeCount): void {
        if ($log->action_type === 'merged' && (int) $log->item_id === $failingId) {
            expect(DB::table('action_logs')->where('action_type', 'merged')->count())->toBe($previousMergeCount);
            throw new RuntimeException('Forced merge failure');
        }
    });

    expect(fn () => MergeUsersAction::run($target, $source))->toThrow(RuntimeException::class, 'Forced merge failure');

    expect((int) $asset->fresh()->assigned_to)->toBe($source->id)
        ->and((int) $history->fresh()->target_id)->toBe($source->id)
        ->and($source->fresh()->trashed())->toBeFalse()
        ->and($target->companies()->where('companies.id', $company->id)->exists())->toBeFalse()
        ->and(Actionlog::where('action_type', 'merged')->count())->toBe(0);
})->with(['source', 'survivor']);

test('invalid merge participants are rejected before anything is transferred', function (string $state, string $exceptionClass) {
    $source = User::factory()->create();
    $target = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($source)->create();
    if ($state === 'same user') {
        $target = $source;
    } elseif ($state === 'deleted source') {
        $source->delete();
    } elseif ($state === 'deleted target') {
        $target->delete();
    } else {
        $target = User::factory()->make();
    }

    expect(fn () => MergeUsersAction::run($target, $source))->toThrow($exceptionClass);
    expect((int) $asset->fresh()->assigned_to)->toBe($source->id)
        ->and(Actionlog::where('action_type', 'merged')->count())->toBe(0);
})->with([
    ['same user', InvalidArgumentException::class],
    ['deleted source', ModelNotFoundException::class],
    ['deleted target', ModelNotFoundException::class],
    ['unsaved target', InvalidArgumentException::class],
]);

test('console merges preserve source company memberships using the shared operation', function () {
    $this->settings->enableMultipleFullCompanySupport();
    [$companyA, $companyB] = Company::factory()->count(2)->create();
    $source = User::factory()->forCompany($companyA)->create(['username' => 'merge-test']);
    $target = User::factory()->forCompany($companyB)->create(['username' => 'merge-test@example.com']);

    $this->artisan('snipeit:merge-users')->assertExitCode(0);

    expect($source->fresh()->trashed())->toBeTrue()
        ->and(DB::table('company_user')->where('user_id', $target->id)->orderBy('company_id')->pluck('company_id')->all())
        ->toBe([$companyA->id, $companyB->id])
        ->and(Actionlog::where('item_type', User::class)->where('item_id', $source->id)
            ->where('action_type', 'merged')->count())->toBe(1);
});

test('acceptance history keeps its asset identity when the recipient is merged', function () {
    $source = User::factory()->create();
    $target = User::factory()->create();
    $acceptance = Actionlog::factory()->acceptedSignature()->create(['target_id' => $source->id]);
    $assetId = $acceptance->item_id;

    MergeUsersAction::run($target, $source);

    expect((int) $acceptance->fresh()->target_id)->toBe($target->id)
        ->and($acceptance->fresh()->item_id)->toBe($assetId)
        ->and($acceptance->fresh()->item_type)->toBe(Asset::class);
});

test('a rejected asset save aborts the merge without retiring the source', function () {
    $source = User::factory()->create();
    $target = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($source)->create();
    Event::listen('eloquent.saving: '.Asset::class, static function (Asset $item) use ($target): ?bool {
        if ((int) $item->assigned_to === (int) $target->id) {
            return false;
        }

        return null;
    });

    expect(fn () => MergeUsersAction::run($target, $source))->toThrow(RuntimeException::class, 'Could not transfer an asset');

    expect($source->fresh()->trashed())->toBeFalse()
        ->and((int) $asset->fresh()->assigned_to)->toBe($source->id)
        ->and(Actionlog::where('action_type', 'merged')->count())->toBe(0);
});

test('merge retirement cleanup commits or rolls back with the merge log', function (bool $fail) {
    $source = User::factory()->create(['start_date' => '2025-01-02']);
    $target = User::factory()->create();
    $request = CheckoutRequest::factory()->create(['user_id' => $source->id]);
    $source->forceSyncCalendarEvents();
    $calendarIds = CalendarEvent::where('source_type', User::class)->where('source_id', $source->id)->pluck('id');
    expect($calendarIds)->not->toBeEmpty();
    $clientId = (string) Str::uuid();
    $tokenId = 'merge-token-'.$source->id;
    $refreshId = 'merge-refresh-'.$source->id;
    DB::table('oauth_clients')->insert([
        'id' => $clientId,
        'name' => 'Merge test client',
        'secret' => 'secret',
        'redirect' => 'http://localhost/callback',
        'personal_access_client' => 1,
        'password_client' => 0,
        'revoked' => 0,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
    DB::table('oauth_access_tokens')->insert([
        'id' => $tokenId,
        'user_id' => $source->id,
        'client_id' => $clientId,
        'name' => 'Merge test token',
        'scopes' => '[]',
        'revoked' => 0,
        'expires_at' => now()->addDay(),
    ]);
    DB::table('oauth_refresh_tokens')->insert([
        'id' => $refreshId,
        'access_token_id' => $tokenId,
        'revoked' => 0,
        'expires_at' => now()->addDays(7),
    ]);

    if ($fail) {
        Event::listen('eloquent.saving: '.Actionlog::class, static function (Actionlog $log) use ($source): void {
            if ($log->action_type === 'merged' && (int) $log->item_id === $source->id) {
                throw new RuntimeException('Forced merge failure');
            }
        });
        expect(fn () => MergeUsersAction::run($target, $source))->toThrow(RuntimeException::class, 'Forced merge failure');
    } else {
        MergeUsersAction::run($target, $source);
    }

    expect(Actionlog::where('action_type', 'merged')->count())->toBe($fail ? 0 : 2)
        ->and($source->fresh()->trashed())->toBe(! $fail)
        ->and($request->fresh()->trashed())->toBe(! $fail)
        ->and((bool) DB::table('oauth_access_tokens')->where('id', $tokenId)->value('revoked'))->toBe(! $fail)
        ->and((bool) DB::table('oauth_refresh_tokens')->where('id', $refreshId)->value('revoked'))->toBe(! $fail)
        ->and(CalendarEvent::whereIn('id', $calendarIds)->count())->toBe($fail ? $calendarIds->count() : 0);
})->with(['committed' => [false], 'rolled back' => [true]]);

test('a deleting event can veto a merge and roll back its transfers', function () {
    $source = User::factory()->create();
    $target = User::factory()->create();
    $asset = Asset::factory()->assignedToUser($source)->create();
    Event::listen('eloquent.deleting: '.User::class, static function (User $user) use ($source): ?bool {
        if ($user->id === $source->id) {
            return false;
        }

        return null;
    });

    expect(fn () => MergeUsersAction::run($target, $source))->toThrow(RuntimeException::class, 'Could not delete the model');

    expect($source->fresh()->trashed())->toBeFalse()
        ->and((int) $asset->fresh()->assigned_to)->toBe($source->id)
        ->and(Actionlog::where('action_type', 'merged')->count())->toBe(0);
});

test('each merge entry point stores exactly two mirrored merge records', function (string $entryPoint) {
    $source = User::factory()->create(['username' => 'merge-entry-point']);
    $target = User::factory()->create(['username' => 'merge-entry-point@example.test']);

    if ($entryPoint === 'cli') {
        $this->artisan('snipeit:merge-users')->assertExitCode(0);
    } else {
        $this->actingAs(User::factory()->superuser()->create())
            ->post(route('users.merge.save'), [
                'ids_to_merge' => [$source->id],
                'merge_into_id' => $target->id,
            ])->assertRedirect(route('users.index'))->assertSessionHas('success');
    }

    $rows = DB::table('action_logs')->where('action_type', 'merged')->get();
    expect($rows)->toHaveCount(2);
    $log = $rows->where('item_id', $source->id)->sole();
    $survivorLog = $rows->where('item_id', $target->id)->sole();
    expect($survivorLog->item_type)->toBe(User::class)
        ->and($survivorLog->target_type)->toBe(User::class)
        ->and((int) $survivorLog->target_id)->toBe($source->id);
    expect($log->item_type)->toBe(User::class)
        ->and((int) $log->item_id)->toBe($source->id)
        ->and($log->target_type)->toBe(User::class)
        ->and((int) $log->target_id)->toBe($target->id)
        ->and(json_decode($log->log_meta, true))->toBe([
            'deleted_at' => ['old' => null, 'new' => $source->fresh()->getRawOriginal('deleted_at')],
        ]);
    expect(DB::table('action_logs')->where('item_type', User::class)->where('item_id', $source->id)
        ->whereIn('action_type', ['merged', 'delete', 'update'])->count())->toBe(1);

    foreach ([$source, $target] as $user) {
        expect($user->historyIncludingAsTarget()->where('action_type', 'merged')->pluck('id')->all())
            ->toEqualCanonicalizing([(int) $log->id, (int) $survivorLog->id]);
    }
})->with(['cli', 'bulk users']);
