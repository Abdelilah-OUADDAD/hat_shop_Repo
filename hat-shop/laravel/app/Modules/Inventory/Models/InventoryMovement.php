<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Inventory\Enums\MovementType;
use Illuminate\Database\Eloquent\Model;

/** Append-only ledger (PostgreSQL trigger blocks UPDATE and DELETE). */
class InventoryMovement extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = [
        'variant_id', 'type', 'on_hand_delta', 'reserved_delta', 'on_hand_after', 'reserved_after',
        'reservation_id', 'order_id', 'actor_id', 'reason',
    ];

    protected function casts(): array
    {
        return ['type' => MovementType::class];
    }
}
