<?php

namespace App\Modules\Customers\Models;

use App\Modules\Shipping\Models\City;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerAddress extends Model
{
    protected $fillable = ['user_id', 'label', 'recipient_name', 'phone', 'city_id', 'address_line', 'neighborhood', 'postal_code', 'is_default'];

    protected function casts(): array
    {
        return ['is_default' => 'boolean'];
    }

    public function city(): BelongsTo
    {
        return $this->belongsTo(City::class);
    }
}
