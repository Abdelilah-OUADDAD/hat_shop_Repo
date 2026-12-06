<?php

namespace App\Modules\Cart\Models;

use App\Modules\Cart\Enums\CartStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Cart extends Model
{
    protected $fillable = ['user_id', 'guest_token', 'status', 'last_activity_at'];

    protected function casts(): array
    {
        return ['status' => CartStatus::class, 'last_activity_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(CartItem::class);
    }
}
