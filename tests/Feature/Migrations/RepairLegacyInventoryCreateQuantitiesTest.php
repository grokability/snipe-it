<?php

namespace Tests\Feature\Migrations;

use App\Enums\ActionType;
use App\Models\Accessory;
use App\Models\AccessoryCheckout;
use App\Models\Actionlog;
use App\Models\Component;
use App\Models\Consumable;
use Illuminate\Support\Facades\DB;

function repairLegacyInventoryQuantities(): void
{
    $migration = require database_path('migrations/2026_12_28_212434_repair_legacy_inventory_create_quantities.php');
    $migration->up();
}

/** @param class-string<Accessory|Consumable|Component> $modelClass */
function legacyStockItem(string $modelClass = Accessory::class): Accessory|Consumable|Component
{
    test()->freezeTime();
    $item = $modelClass::factory()->create(['qty' => 3, 'legacy_qty' => 3]);
    $item->orderItems()->sole()->order->update(['order_number' => 'PO-20370']);
    $item->log()->where('action_type', ActionType::Create->value)
        ->update(['quantity' => 1, 'order_item_id' => null]);

    return $item;
}

function simulateLateInventorySnapshot(): void
{
    DB::table('migrations')
        ->where('migration', '2026_08_03_143500_snapshot_qty_to_legacy_qty_on_inventory_tables')
        ->increment('batch');
}

test('restores remaining stock and create history when reconciliation ran before the snapshot', function (string $modelClass) {
    simulateLateInventorySnapshot();
    $item = legacyStockItem($modelClass);
    DB::table($item->getTable())->where('id', $item->id)->update(['qty' => 1, 'legacy_qty' => 1]);

    repairLegacyInventoryQuantities();
    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe(3);
    expect($item->orderItems()->sole()->qty)->toBe(3);
    expect((int) $item->log()->sole()->quantity)->toBe(3);
    expect((int) $item->legacy_qty)->toBe(1);
})->with([
    'accessory' => Accessory::class,
    'consumable' => Consumable::class,
    'component' => Component::class,
]);

test('corrects the default create quantity after the snapshot already restored stock', function () {
    $item = legacyStockItem();
    AccessoryCheckout::factory()->for($item)->create();

    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe(2);
    expect((int) $item->log()->where('action_type', ActionType::Create->value)->sole()->quantity)->toBe(3);
});

test('preserves deliberate stock changes and confirmations', function (int $delta, int $expected) {
    $item = legacyStockItem();
    $item->adjustQuantity($delta, 'Physical count');

    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe($expected);
    expect((int) $item->log()->where('action_type', ActionType::Create->value)->sole()->quantity)->toBe(1);
})->with(['decrement to one' => [-2, 1], 'confirmed count' => [0, 3]]);

test('preserves a genuine initial quantity of one followed by a legacy edit', function () {
    $item = legacyStockItem();
    Actionlog::factory()->create([
        'item_type' => Accessory::class,
        'item_id' => $item->id,
        'action_type' => ActionType::Update->value,
        'log_meta' => json_encode(['qty' => ['old' => 1, 'new' => 3]]),
    ]);

    repairLegacyInventoryQuantities();

    expect((int) $item->log()->where('action_type', ActionType::Create->value)->sole()->quantity)->toBe(1);
});

test('does not infer stock from ambiguous order lines', function () {
    $item = legacyStockItem();
    $item->orderItems()->sole()->replicate()->save();
    DB::table('accessories')->where('id', $item->id)->update(['qty' => 1]);

    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe(1);
    expect((int) $item->log()->sole()->quantity)->toBe(1);
});

test('does not override a missing or conflicting pre-reconciliation snapshot', function (?int $snapshot) {
    $item = legacyStockItem();
    DB::table('accessories')->where('id', $item->id)->update(['qty' => 1, 'legacy_qty' => $snapshot]);

    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe(1);
    expect((int) $item->log()->sole()->quantity)->toBe(1);
})->with(['no snapshot' => null, 'originally one' => 1, 'different count' => 4]);

test('rejects a later purchase as evidence of the initial stock even with a late snapshot', function () {
    simulateLateInventorySnapshot();
    $item = legacyStockItem();
    DB::table('accessories')->where('id', $item->id)->update(['qty' => 1, 'legacy_qty' => 1]);
    $item->orderItems()->update(['created_at' => now()->addDay()]);

    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe(1);
    expect((int) $item->log()->sole()->quantity)->toBe(1);
});

test('skips duplicate create events and deleted order lines', function () {
    $duplicate = legacyStockItem();
    $duplicate->log()->sole()->replicate()->save();
    $deleted = legacyStockItem();
    $deleted->orderItems()->delete();

    repairLegacyInventoryQuantities();

    expect($duplicate->log()->pluck('quantity')->all())->toBe([1, 1]);
    expect((int) $deleted->log()->sole()->quantity)->toBe(1);
});

test('keeps records of other item types separate when ids coincide', function () {
    $item = legacyStockItem();
    DB::table('accessories')->where('id', $item->id)->update(['qty' => 1]);
    $other = Consumable::factory()->create(['id' => $item->id, 'qty' => 6]);
    $other->adjustQuantity(-1, 'Damaged');

    repairLegacyInventoryQuantities();

    expect($item->refresh()->numRemaining())->toBe(3);
    expect((int) $item->log()->sole()->quantity)->toBe(3);
    expect($other->refresh()->numRemaining())->toBe(5);
});
