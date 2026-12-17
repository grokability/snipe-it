<?php

/**
 * The Loggable trait provides the logCheckout() / logCheckin() helpers used by
 * every checkout-capable model. logCheckout() throws MissingLogTarget when the
 * caller can't hand it a valid target so callers wrapping their work in a
 * DB::transaction can catch it specifically, roll back cleanly, and return a
 * proper 4xx response body instead of leaking an unhandled 500.
 */

namespace Tests\Unit\Models;

use App\Enums\ActionType;
use App\Exceptions\MissingLogTarget;
use App\Models\Accessory;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Group;
use App\Models\Location;
use App\Models\SCIMUser;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

test('user credential changes are masked in the log', function (string $modelClass, string $field) {
    $attributes = User::factory()->make()->getAttributes();
    $user = new $modelClass;
    $user->setRawAttributes(array_merge($attributes, [$field => 'original-secret']), true);
    $user->setAttribute($field, 'changed-secret');

    expect($user->get_changes())->toBe([
        $field => ['old' => '*************', 'new' => '*************'],
    ]);
})->with([
    'user' => [User::class],
    'SCIM user' => [SCIMUser::class],
])->with([
    'password',
    'remember_token',
    'reset_password_code',
    'persist_code',
    'two_factor_secret',
    'activation_code',
]);

test('user changes include previously omitted fields and mask credentials', function () {
    $user = User::factory()->make([
        'first_name' => 'Original',
        'remember_token' => 'original-token',
        'two_factor_enabled' => 0,
    ]);
    $user->syncOriginal();
    $user->first_name = 'Updated';
    $user->remember_token = 'changed-token';
    $user->two_factor_enabled = 1;

    expect($user->get_changes())->toEqual([
        'first_name' => ['old' => 'Original', 'new' => 'Updated'],
        'remember_token' => ['old' => '*************', 'new' => '*************'],
        'two_factor_enabled' => ['old' => 0, 'new' => 1],
    ]);
});

test('models without masked fields log ordinary value changes', function () {
    $location = Location::factory()->make(['name' => 'Original', 'created_by' => 1]);
    $location->syncOriginal();
    $location->name = 'Updated';

    expect($location->get_changes())->toBe([
        'name' => ['old' => 'Original', 'new' => 'Updated'],
    ]);
});

test('credential-only user changes produce a masked audit event', function (?string $oldToken, ?string $newToken) {
    $user = User::factory()->create(['remember_token' => $oldToken]);
    $user->remember_token = $newToken;

    expect($user->save())->toBeTrue();

    $log = Actionlog::where('item_type', User::class)->where('item_id', $user->id)
        ->where('action_type', 'update')->sole();

    expect(json_decode($log->getRawOriginal('log_meta'), true))->toBe([
        'remember_token' => ['old' => '*************', 'new' => '*************'],
    ])
        ->and($user->fresh()->remember_token)->toBe($newToken);
})->with([
    'setting' => [null, 'new-secret-token'],
    'rotating' => ['old-secret-token', 'new-secret-token'],
    'clearing' => ['old-secret-token', null],
]);

/**
 * @param  class-string<Model>  $modelClass
 */
test('initial inventory has one create log and does not leak metadata into updates', function (string $modelClass, int $quantity) {
    $creator = User::factory()->create();
    $item = $modelClass::factory()->make(['qty' => $quantity, 'created_by' => $creator->id]);
    $item->setImported(true);

    expect($item->save())->toBeTrue();

    $log = Actionlog::where('item_type', $modelClass)->where('item_id', $item->id)->sole();
    $line = $item->orderItems()->first();

    expect($log->action_type)->toBe('create');
    expect((int) $log->quantity)->toBe($quantity);
    expect($log->order_item_id)->toBe($line?->id);
    expect($item->orderItems()->count())->toBe($quantity > 0 ? 1 : 0);
    expect($log->created_by)->toBe($creator->id);
    expect($log->action_source)->toBe('importer');

    $item->name = 'Renamed inventory';
    expect($item->save())->toBeTrue();

    $update = Actionlog::where('item_type', $modelClass)
        ->where('item_id', $item->id)
        ->where('action_type', 'update')
        ->sole();

    expect($update->order_item_id)->toBeNull();
    expect((int) $update->quantity)->toBe(1);
})->with([
    'stocked accessory' => [Accessory::class, 4],
    'empty accessory' => [Accessory::class, 0],
    'stocked component' => [Component::class, 4],
    'stocked consumable' => [Consumable::class, 4],
    'empty consumable' => [Consumable::class, 0],
]);

dataset('membershipSyncs', function () {
    return [
        'companies' => ['syncCompaniesWithLogging', Company::class],
        'groups' => ['syncGroupsWithLogging', Group::class],
    ];
});

/**
 * @param  class-string<Model>  $membershipClass
 */
test('membership changes do not merge into a create log', function (string $syncMethod, string $membershipClass) {
    $user = User::factory()->create();
    $membership = $membershipClass::factory()->create();

    $user->{$syncMethod}([$membership->id]);

    $logs = Actionlog::where('item_type', User::class)->where('item_id', $user->id)->orderBy('id')->get();

    expect($logs->pluck('action_type')->all())->toBe(['create', 'update']);
    expect(json_decode($logs->first()->log_meta, true))->toBe([]);
})->with('membershipSyncs');

/**
 * @param  class-string<Model>  $membershipClass
 */
test('a save without changes clears the previous log reference', function (string $syncMethod, string $membershipClass) {
    $user = User::factory()->create(['jobtitle' => 'Engineer']);
    $membership = $membershipClass::factory()->create();
    $user->jobtitle = 'Senior Engineer';
    expect($user->save())->toBeTrue();
    expect($user->save())->toBeTrue();

    $user->{$syncMethod}([$membership->id]);

    $logs = Actionlog::where('item_type', User::class)
        ->where('item_id', $user->id)
        ->where('action_type', 'update')
        ->orderBy('id')
        ->get();

    expect($logs)->toHaveCount(2);
    expect(array_keys(json_decode($logs->first()->log_meta, true)))->toBe(['jobtitle']);
})->with('membershipSyncs');

test('log checkout throws missing log target when target is missing', function () {
    $this->actingAs(User::factory()->create());
    $asset = Asset::factory()->create();

    test()->expectException(MissingLogTarget::class);

    $asset->logCheckout('some note', null);
});

test('log checkout throws missing log target when target has no id', function () {
    $this->actingAs(User::factory()->create());
    $asset = Asset::factory()->create();

    // Fresh, unsaved model: a real object but its id is null, so the
    // shape check should refuse to log against it.
    $badTarget = new User;

    test()->expectException(MissingLogTarget::class);

    $asset->logCheckout('some note', $badTarget);
});

test('deletion respects a selected action and emits normal deletion events', function (?ActionType $action, string $expectedAction) {
    $user = User::factory()->create();
    $events = [];
    foreach (['deleting', 'trashed', 'deleted'] as $name) {
        Event::listen('eloquent.'.$name.': '.User::class, static function (User $item) use ($user, $name, &$events): void {
            if ($item->id === $user->id) {
                $events[] = $name;
            }
        });
    }
    if ($action !== null) {
        $user->setLogActionType($action);
    }

    expect($user->delete())->toBeTrue();

    $log = Actionlog::where('item_type', User::class)->where('item_id', $user->id)
        ->where('action_type', '!=', 'create')->sole();
    expect($log->action_type)->toBe($expectedAction)
        ->and(json_decode($log->log_meta, true))->toBe([
            'deleted_at' => ['old' => null, 'new' => $user->getRawOriginal('deleted_at')],
        ])
        ->and($events)->toBe(['deleting', 'trashed', 'deleted']);
})->with([
    'default deletion' => [null, 'delete'],
    'declared merge' => [ActionType::Merged, 'merged'],
]);

test('logAndPerform owns deletion and returns its single lifecycle log', function () {
    $user = User::factory()->create();

    $log = $user->logAndPerform('delete', ActionType::Merged, static function (User $locked): void {
        expect($locked->trashed())->toBeFalse();
        $locked->setLogNote('Merged retirement');
    });

    expect($log->action_type)->toBe('merged')
        ->and($log->note)->toBe('Merged retirement')
        ->and($user->fresh()->trashed())->toBeTrue()
        ->and(Actionlog::where('item_type', User::class)->where('item_id', $user->id)
            ->whereIn('action_type', ['merged', 'delete', 'update'])->pluck('id')->all())->toBe([$log->id]);
});

test('deletion originals do not leak into later updates after restoring the same instance', function () {
    $user = User::factory()->create(['first_name' => 'Original']);
    $user->delete();
    $user->restore();
    $user->first_name = 'Updated';

    expect($user->save())->toBeTrue();

    $log = Actionlog::where('item_type', User::class)->where('item_id', $user->id)
        ->where('action_type', 'update')->sole();
    expect(json_decode($log->log_meta, true))->toBe([
        'first_name' => ['old' => 'Original', 'new' => 'Updated'],
    ]);
});

test('hard deletion does not invent a deleted at field change', function () {
    $user = User::factory()->create();

    expect($user->forceDelete())->toBeTrue();

    $log = Actionlog::where('item_type', User::class)->where('item_id', $user->id)
        ->where('action_type', 'delete')->sole();
    expect(json_decode($log->log_meta, true))->toBe([]);
});

test('logAndPerform restores a trashed model with its normal restoration events', function (ActionType $action) {
    $user = User::factory()->create(['first_name' => 'Original']);
    $user->delete();
    $deletedAt = $user->getRawOriginal('deleted_at');
    $events = [];
    foreach (['restoring', 'restored'] as $name) {
        Event::listen('eloquent.'.$name.': '.User::class, static function (User $item) use ($user, $name, &$events): void {
            if ($item->id === $user->id) {
                $events[] = $name;
            }
        });
    }

    $log = $user->logAndPerform('restore', $action, static function (User $locked): void {
        $locked->first_name = 'Restored';
    });

    expect($user->fresh()->trashed())->toBeFalse()
        ->and($log->action_type)->toBe($action->value)
        ->and(json_decode($log->log_meta, true))->toEqual([
            'first_name' => ['old' => 'Original', 'new' => 'Restored'],
            'deleted_at' => ['old' => $deletedAt, 'new' => null],
        ])
        ->and($events)->toBe(['restoring', 'restored'])
        ->and(Actionlog::where('item_type', User::class)->where('item_id', $user->id)
            ->where('action_type', $action->value)->count())->toBe(1);
})->with([
    'restore action' => [ActionType::Restore],
    'explicit update action' => [ActionType::Update],
]);

test('logAndPerform can permanently delete a trashed model', function () {
    $user = User::factory()->create();
    $user->delete();
    $events = [];
    Event::listen('eloquent.forceDeleted: '.User::class, static function (User $item) use (&$events): void {
        $events[] = $item->id;
    });

    $log = $user->logAndPerform('forceDelete', ActionType::Delete, static function (User $locked): void {
        $locked->setLogNote('Permanent deletion');
    });

    expect(User::withTrashed()->find($user->id))->toBeNull()
        ->and($log->note)->toBe('Permanent deletion')
        ->and($log->action_type)->toBe('delete')
        ->and($events)->toBe([$user->id]);
});

test('unsupported persistence methods are rejected before the callback runs', function (string $method) {
    $user = User::factory()->create(['first_name' => 'Original']);
    $called = false;

    expect(fn () => $user->logAndPerform($method, ActionType::Update, static function (User $locked) use (&$called): void {
        $called = true;
        $locked->first_name = 'Changed';
    }))->toThrow(\InvalidArgumentException::class, 'Unsupported persistence method');

    expect($called)->toBeFalse()
        ->and($user->fresh()->first_name)->toBe('Original');
})->with(['saveQuietly', 'deleteQuietly', 'forceFill', 'missingMethod']);

test('a vetoed restoration rolls back callback changes and creates no restore log', function () {
    $user = User::factory()->create(['first_name' => 'Original']);
    $user->delete();
    Event::listen('eloquent.restoring: '.User::class, static fn (): bool => false);

    expect(fn () => $user->logAndPerform('restore', ActionType::Restore, static function (User $locked): void {
        $locked->first_name = 'Changed';
    }))->toThrow(\RuntimeException::class, 'Could not restore the model');

    expect($user->fresh()->trashed())->toBeTrue()
        ->and($user->fresh()->first_name)->toBe('Original')
        ->and(Actionlog::where('item_type', User::class)->where('item_id', $user->id)
            ->where('action_type', 'restore')->count())->toBe(0);
});
