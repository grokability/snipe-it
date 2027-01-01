<?php

use App\Enums\ActionType;
use App\Models\Accessory;
use App\Models\Component;
use App\Models\Consumable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Orders backfill copied the pre-upgrade stock before reconciliation
 * could reset it to the old create log's default of one (#20370). Some
 * installs ran reconciliation before the snapshot migration was added,
 * so the #19474 restore only had a snapshot of the reset count.
 */
return new class extends Migration
{
    private const INVENTORY = [
        'accessories' => Accessory::class,
        'consumables' => Consumable::class,
        'components' => Component::class,
    ];

    public function up(): void
    {
        $batches = app('migration.repository')->getMigrationBatches();
        $snapshot = $batches['2026_08_03_143500_snapshot_qty_to_legacy_qty_on_inventory_tables'] ?? null;
        $reconcile = $batches['2026_08_03_144000_reconcile_inventory_qty_from_action_logs'] ?? null;
        $lateSnapshot = $snapshot !== null && $reconcile !== null && $snapshot > $reconcile;

        foreach (self::INVENTORY as $table => $type) {
            DB::table($table)
                ->select('id')
                ->whereNull('deleted_at')
                ->where('legacy_qty', '>', 0)
                ->chunkById(500, function (Collection $items) use ($table, $type, $lateSnapshot): void {
                    DB::transaction(fn () => $this->repairChunk($table, $type, $lateSnapshot, $items->pluck('id')));
                });
        }
    }

    private function repairChunk(string $table, string $type, bool $lateSnapshot, Collection $ids): void
    {
        $rows = $this->candidates($table, $type, $lateSnapshot)
            ->whereIn('stock.id', $ids)
            ->lockForUpdate()
            ->get();

        foreach ($rows->groupBy('ordered_qty') as $quantity => $group) {
            $reset = $group->where('qty', 1);
            if ($reset->isNotEmpty()) {
                DB::table($table)->whereIn('id', $reset->pluck('id'))->update(['qty' => $quantity]);
            }

            DB::table('action_logs')->whereIn('id', $group->pluck('log_id'))->update(['quantity' => $quantity]);
        }
    }

    /**
     * Only a single backfilled line and an unlinked default create log
     * can establish the starting quantity. Older versions recorded direct
     * edits to qty in update metadata. Even a deleted adjustment makes
     * the current count ambiguous.
     */
    private function candidates(string $table, string $type, bool $lateSnapshot): Builder
    {
        $otherLines = DB::table('order_items as other')
            ->where('other.item_type', $type)
            ->whereColumn('other.item_id', 'stock.id')
            ->whereColumn('other.id', '!=', 'line.id');

        $otherChanges = DB::table('action_logs as changes')
            ->where('changes.item_type', $type)
            ->whereColumn('changes.item_id', 'stock.id')
            ->whereColumn('changes.id', '!=', 'creation.id')
            ->where(function (Builder $query): void {
                $query->whereIn('changes.action_type', [ActionType::Create->value, ActionType::QuantityAdjust->value])
                    ->orWhere(function (Builder $query): void {
                        $query->where('changes.action_type', ActionType::Update->value)
                            ->where('changes.log_meta', 'like', '%"qty"%');
                    });
            });

        return DB::table($table.' as stock')
            ->join('order_items as line', 'line.item_id', '=', 'stock.id')
            ->join('orders', 'orders.id', '=', 'line.order_id')
            ->join('action_logs as creation', 'creation.item_id', '=', 'stock.id')
            ->whereNull('stock.deleted_at')
            ->whereNull('orders.deleted_at')
            ->whereNull('line.deleted_at')
            ->whereNull('creation.deleted_at')
            ->where('line.item_type', $type)
            ->where('line.qty', '>', 1)
            ->where('creation.item_type', $type)
            ->where('creation.action_type', ActionType::Create->value)
            ->where('creation.quantity', 1)
            ->whereNull('creation.order_item_id')
            ->whereNotExists($otherLines)
            ->whereNotExists($otherChanges)
            ->where(function (Builder $query): void {
                $query->where('stock.qty', 1)->orWhereColumn('stock.qty', 'line.qty');
            })
            ->where(function (Builder $query) use ($lateSnapshot): void {
                $query->whereColumn('stock.legacy_qty', 'line.qty');
                if ($lateSnapshot) {
                    // The backfill copied the item's creation time onto its order line.
                    $query->orWhere(function (Builder $query): void {
                        $query->where('stock.legacy_qty', 1)
                            ->where('stock.qty', 1)
                            ->whereColumn('stock.created_at', 'line.created_at');
                    });
                }
            })
            ->select('stock.id', 'stock.qty', 'line.qty as ordered_qty', 'creation.id as log_id');
    }

    public function down(): void
    {
        // Reverting would reset genuine stock counts and erase later changes.
    }
};
