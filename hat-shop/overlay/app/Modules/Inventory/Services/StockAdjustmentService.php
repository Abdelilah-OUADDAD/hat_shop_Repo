<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\DTOs\StockAdjustmentData;
use App\Modules\Inventory\DTOs\StockChange;
use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Events\VariantRestocked;
use App\Modules\Inventory\Exceptions\InvalidStockAdjustmentException;
use App\Modules\Inventory\Models\InventoryLevel;
use Illuminate\Support\Facades\DB;

/** Changes to physical stock (initial stock, restock, corrections, returns). Reservations live elsewhere. */
final class StockAdjustmentService
{
    public function __construct(private readonly InventoryLedger $ledger) {}

    /** Creates the inventory row for a new variant. Quantity 0 is allowed (sold out from the start). */
    public function initialStock(int $variantId, int $quantity, ?int $actorId = null): StockChange
    {
        if ($quantity < 0) {
            throw new InvalidStockAdjustmentException('Initial stock cannot be negative.');
        }

        return DB::transaction(function () use ($variantId, $quantity, $actorId): StockChange {
            $level = InventoryLevel::query()->lockForUpdate()->find($variantId);
            if ($level !== null) {
                throw new InvalidStockAdjustmentException("Variant {$variantId} already has an inventory record.");
            }
            $level = InventoryLevel::create(['variant_id' => $variantId, 'on_hand' => $quantity, 'reserved' => 0]);
            $level->refresh();
            if ($quantity === 0) {
                return new StockChange($variantId, 0, 0, 0, 0, 0);
            }
            $movement = $this->ledger->record($level, MovementType::InitialStock, $quantity, 0, actorId: $actorId);

            return new StockChange($variantId, $level->on_hand, 0, 0, $level->available, $movement->id);
        }, 3);
    }

    public function restock(int $variantId, int $quantity, ?int $actorId = null, ?string $reason = null): StockChange
    {
        $this->assertPositive($quantity);

        return $this->apply($variantId, $quantity, MovementType::Restock, $actorId, $reason);
    }

    /** Signed correction (e.g. stocktake). A reason is required. */
    public function adjust(StockAdjustmentData $data): StockChange
    {
        if ($data->delta === 0 || trim($data->reason) === '') {
            throw new InvalidStockAdjustmentException('An adjustment needs a non-zero quantity and a reason.');
        }

        return $this->apply($data->variantId, $data->delta, MovementType::Adjustment, $data->actorId, $data->reason);
    }

    /** Order cancelled before it left the warehouse: put the units back on the shelf. */
    public function restoreFromCancellation(int $variantId, int $quantity, int $orderId, ?int $actorId = null): StockChange
    {
        $this->assertPositive($quantity);

        return $this->apply($variantId, $quantity, MovementType::CancellationRestock, $actorId, null, $orderId);
    }

    /** Goods came back and an admin confirmed they can be sold again. */
    public function recordReturn(int $variantId, int $quantity, int $orderId, int $actorId, string $reason): StockChange
    {
        $this->assertPositive($quantity);

        return $this->apply($variantId, $quantity, MovementType::Return, $actorId, $reason, $orderId);
    }

    private function apply(int $variantId, int $delta, MovementType $type, ?int $actorId, ?string $reason, ?int $orderId = null): StockChange
    {
        $change = DB::transaction(function () use ($variantId, $delta, $type, $actorId, $reason, $orderId): StockChange {
            $level = InventoryLevel::query()->whereKey($variantId)->lockForUpdate()->first()
                ?? throw new InvalidStockAdjustmentException("Variant {$variantId} has no inventory record.");

            $availableBefore = $level->available;
            if ($level->on_hand + $delta < $level->reserved) {
                throw new InvalidStockAdjustmentException('Stock cannot drop below the quantity currently reserved by customers.');
            }
            $level->on_hand += $delta;
            $level->save();
            $level->refresh();
            $movement = $this->ledger->record($level, $type, $delta, 0, orderId: $orderId, actorId: $actorId, reason: $reason);

            return new StockChange($variantId, $level->on_hand, $level->reserved, $availableBefore, $level->available, $movement->id);
        }, 3);

        // Runs only after the transaction has committed (immediately when none is open): never inside the lock.
        if ($change->becameAvailable()) {
            DB::afterCommit(fn () => event(new VariantRestocked($variantId)));
        }

        return $change;
    }

    private function assertPositive(int $quantity): void
    {
        if ($quantity < 1) {
            throw new InvalidStockAdjustmentException('Quantity must be at least 1.');
        }
    }
}
