<?php

namespace App\Modules\Shipping\Models;

use App\Modules\Shipping\Enums\ShipmentStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Shipment extends Model
{
    protected $guarded = ['id', 'status'];

    protected function casts(): array
    {
        return ['status' => ShipmentStatus::class, 'shipping_fee' => 'decimal:2', 'cod_amount' => 'decimal:2'];
    }

    public function events(): HasMany
    {
        return $this->hasMany(ShipmentEvent::class)->orderBy('occurred_at');
    }
}
