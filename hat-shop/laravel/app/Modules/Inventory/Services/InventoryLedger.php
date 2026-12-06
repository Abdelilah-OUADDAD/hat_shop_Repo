<?php

namespace App\Modules\Inventory\Services;

use App\Modules\Inventory\Enums\MovementType;
use App\Modules\Inventory\Models\InventoryLevel;
use App\Modules\Inventory\Models\InventoryMovement;

/** Writes the append-only movement that records a change just applied to a (locked) inventory level. */
final class InventoryLedger
{
    public function record(
        InventoryLevel $level,
        MovementType $type,
        int $onHandDelta,
        int $reservedDelta,
        ?int $reservationId = null,
        ?int $orderId = null,
        ?int $actorId = null,
        ?string $reason = null,
    ): InventoryMovement {
        return InventoryMovement::create([
            'variant_id' => $level->variant_id,
            'type' => $type->value,
            'on_hand_delta' => $onHandDelta,
            'reserved_delta' => $reservedDelta,
            'on_hand_after' => $level->on_hand,
            'reserved_after' => $level->reserved,
            'reservation_id' => $reservationId,
            'order_id' => $orderId,
            'actor_id' => $actorId,
            'reason' => $reason,
        ]);
    }
}
