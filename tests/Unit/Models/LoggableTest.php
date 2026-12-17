<?php

/**
 * The Loggable trait provides the logCheckout() / logCheckin() helpers used by
 * every checkout-capable model. logCheckout() throws MissingLogTarget when the
 * caller can't hand it a valid target so callers wrapping their work in a
 * DB::transaction can catch it specifically, roll back cleanly, and return a
 * proper 4xx response body instead of leaking an unhandled 500.
 */

namespace Tests\Unit\Models;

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
