<?php

namespace App\Modules\Checkout\Models;

use App\Modules\Checkout\Enums\CheckoutSessionStatus;
use App\Modules\Inventory\Models\InventoryReservation;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CheckoutSession extends Model
{
    use HasUuids;

    protected $fillable = ['cart_id', 'user_id', 'status', 'quoted_subtotal', 'expires_at', 'completed_at', 'cancelled_at'];

    protected function casts(): array
    {
        return [
            'status' => CheckoutSessionStatus::class,
            'quoted_subtotal' => 'decimal:2',
            'expires_at' => 'datetime',
            'completed_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function reservations(): HasMany
    {
        return $this->hasMany(InventoryReservation::class, 'checkout_session_id');
    }
}
