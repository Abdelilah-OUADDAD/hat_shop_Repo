<?php

namespace App\Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Model;

/** Append-only log of provider events; the unique (shipment, provider_event_id) index drops duplicate webhooks. */
class ShipmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'occurred_at' => 'datetime'];
    }
}
