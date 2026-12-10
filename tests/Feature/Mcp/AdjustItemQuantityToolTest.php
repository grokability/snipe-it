<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\AdjustItemQuantityTool;
use App\Models\Accessory;
use App\Models\Component;
use App\Models\Consumable;
use App\Models\Supplier;
use App\Models\User;
use Laravel\Mcp\Request;
use Laravel\Mcp\ResponseFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdjustItemQuantityToolTest extends TestCase
{
    private function handle(array $args): ResponseFactory
    {
        return (new AdjustItemQuantityTool)->handle(new Request($args));
    }

    public static function supportedItemTypes(): array
    {
        return [
            'consumable' => ['consumable'],
            'accessory' => ['accessory'],
            'component' => ['component'],
        ];
    }

    private function createItemOfType(string $type, array $attributes = [])
    {
        return match ($type) {
            'consumable' => Consumable::factory()->create($attributes),
            'accessory' => Accessory::factory()->create($attributes),
            'component' => Component::factory()->create($attributes),
        };
    }

    private function actingAsEditorOf(string $type): User
    {
        $actor = match ($type) {
            'consumable' => User::factory()->editConsumables()->create(),
            'accessory' => User::factory()->editAccessories()->create(),
            'component' => User::factory()->editComponents()->create(),
        };
        $this->actingAs($actor);

        return $actor;
    }

    #[DataProvider('supportedItemTypes')]
    public function test_positive_adjustment_increments_qty_and_writes_order_line(string $itemType): void
    {
        $this->actingAsEditorOf($itemType);
        $item = $this->createItemOfType($itemType, ['qty' => 100]);
        $supplier = Supplier::factory()->create();

        $this->handle([
            'item_type' => $itemType,
            'item_id' => $item->id,
            'amount' => 50,
            'note' => 'Restock',
            'order_number' => 'PO-ADJ-1',
            'supplier_id' => $supplier->id,
            'purchase_date' => '2026-12-10',
            'unit_cost' => 1.37,
        ]);

        $item->refresh();
        $this->assertSame(150, (int) $item->qty);

        // Two OrderItems: the auto-created initial line (qty=100, price=null)
        // and the new acquisition line from the adjustment.
        $lines = $item->orderItems()->orderBy('id')->get();
        $this->assertCount(2, $lines);
        $adjustmentLine = $lines->last();
        $this->assertSame(50, (int) $adjustmentLine->qty);
        $this->assertSame(1.37, (float) $adjustmentLine->price);
        $this->assertSame('PO-ADJ-1', $adjustmentLine->order->order_number);
        $this->assertSame($supplier->id, $adjustmentLine->order->supplier_id);
    }

    #[DataProvider('supportedItemTypes')]
    public function test_negative_adjustment_decrements_qty_without_writing_order_line(string $itemType): void
    {
        // Correction / loss paths write an action_log entry (audit trail)
        // but do NOT write to Orders. Orders is a purchases-only ledger.
        $this->actingAsEditorOf($itemType);
        $item = $this->createItemOfType($itemType, ['qty' => 100]);

        $this->handle([
            'item_type' => $itemType,
            'item_id' => $item->id,
            'amount' => -10,
            'note' => 'Damaged in storage',
        ]);

        $item->refresh();
        $this->assertSame(90, (int) $item->qty);
        $this->assertCount(1, $item->orderItems, 'only the initial auto-created line should exist');
    }

    #[DataProvider('supportedItemTypes')]
    public function test_zero_adjustment_records_audit_without_changing_qty(string $itemType): void
    {
        $this->actingAsEditorOf($itemType);
        $item = $this->createItemOfType($itemType, ['qty' => 50]);

        $this->handle([
            'item_type' => $itemType,
            'item_id' => $item->id,
            'amount' => 0,
            'note' => 'Physical count confirmed',
        ]);

        $item->refresh();
        $this->assertSame(50, (int) $item->qty);
    }

    #[DataProvider('supportedItemTypes')]
    public function test_adjustment_below_zero_is_rejected(string $itemType): void
    {
        $this->actingAsEditorOf($itemType);
        $item = $this->createItemOfType($itemType, ['qty' => 5]);

        $response = $this->handle([
            'item_type' => $itemType,
            'item_id' => $item->id,
            'amount' => -10,
            'note' => 'try to go negative',
        ])->responses()->first();

        $this->assertTrue($response->isError());
        $item->refresh();
        $this->assertSame(5, (int) $item->qty);
    }

    #[DataProvider('supportedItemTypes')]
    public function test_user_without_update_permission_is_rejected(string $itemType): void
    {
        $this->actingAs(User::factory()->create());
        $item = $this->createItemOfType($itemType, ['qty' => 100]);

        $response = $this->handle([
            'item_type' => $itemType,
            'item_id' => $item->id,
            'amount' => 10,
            'note' => 'unauthorized',
        ])->responses()->first();

        $this->assertTrue($response->isError());
        $item->refresh();
        $this->assertSame(100, (int) $item->qty);
    }

    public function test_unsupported_item_type_is_rejected(): void
    {
        $this->actingAs(User::factory()->superuser()->create());

        $response = $this->handle([
            'item_type' => 'asset',
            'item_id' => 1,
            'amount' => 5,
            'note' => 'assets not supported here',
        ])->responses()->first();

        $this->assertTrue($response->isError());
    }

    public function test_missing_item_is_not_found(): void
    {
        $this->actingAs(User::factory()->superuser()->create());

        $response = $this->handle([
            'item_type' => 'consumable',
            'item_id' => 999999,
            'amount' => 5,
            'note' => 'no such item',
        ])->responses()->first();

        $this->assertTrue($response->isError());
    }

    public function test_supplier_resolvable_by_name(): void
    {
        $this->actingAsEditorOf('consumable');
        $item = $this->createItemOfType('consumable', ['qty' => 10]);
        $supplier = Supplier::factory()->create(['name' => 'Acme Rivets Co']);

        $this->handle([
            'item_type' => 'consumable',
            'item_id' => $item->id,
            'amount' => 5,
            'note' => 'Replenish',
            'order_number' => 'PO-NAME-1',
            'supplier_name' => 'Acme Rivets Co',
            'unit_cost' => 0.50,
        ]);

        $line = $item->fresh()->orderItems()->orderByDesc('id')->first();
        $this->assertSame($supplier->id, $line->order->supplier_id);
    }
}
