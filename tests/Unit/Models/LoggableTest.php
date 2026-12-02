<?php

use App\Exceptions\MissingLogTarget;
use App\Models\Accessory;
use App\Models\Actionlog;
use App\Models\Asset;
use App\Models\Company;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * The Loggable trait provides the logCheckout() / logCheckin() helpers used by
 * every checkout-capable model. logCheckout() throws MissingLogTarget when the
 * caller can't hand it a valid target so callers wrapping their work in a
 * DB::transaction can catch it specifically, roll back cleanly, and return a
 * proper 4xx response body instead of leaking an unhandled 500.
 */
test('user password changes are masked in the log', function () {
    $user = User::factory()->make();
    $user->syncOriginal();
    $user->password = 'changed-password';

    expect($user->get_changes())->toBe([
        'password' => ['old' => '*************', 'new' => '*************'],
    ]);
});

test('user changes only include allowed log fields', function () {
    $user = User::factory()->make(['first_name' => 'Original', 'remember_token' => 'original-token']);
    $user->syncOriginal();
    $user->first_name = 'Updated';
    $user->remember_token = 'changed-token';

    expect($user->get_changes())->toBe([
        'first_name' => ['old' => 'Original', 'new' => 'Updated'],
    ]);
});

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
})->with('inventoryModels');

/**
 * @return array<string, array{class-string<Model>, int}>
 */
dataset('inventoryModels', function () {
    return [
        'stocked accessory' => [Accessory::class, 4],
        'empty accessory' => [Accessory::class, 0],
        'stocked component' => [Component::class, 4],
        'stocked consumable' => [Consumable::class, 4],
        'empty consumable' => [Consumable::class, 0],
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

/**
 * @return array<string, array{string, class-string<Model>}>
 */
dataset('membershipSyncs', function () {
    return [
        'companies' => ['syncCompaniesWithLogging', Company::class],
        'groups' => ['syncGroupsWithLogging', Group::class],
    ];
});

test('log checkout throws missing log target when target is missing', function () {
    $this->actingAs(User::factory()->create());
    $asset = Asset::factory()->create();

    $this->expectException(MissingLogTarget::class);

    $asset->logCheckout('some note', null);
});

test('log checkout throws missing log target when target has no id', function () {
    $this->actingAs(User::factory()->create());
    $asset = Asset::factory()->create();

    // Fresh, unsaved model: a real object but its id is null, so the
    // shape check should refuse to log against it.
    $badTarget = new User;

    $this->expectException(MissingLogTarget::class);

    $asset->logCheckout('some note', $badTarget);
});
