<?php

namespace App\Modules\Shipping\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Translatable\HasTranslations;

/** A fee zone: it can be a whole region or a single city. Fees are managed by admins, never hardcoded. */
class ShippingZone extends Model
{
    use HasTranslations;

    public array $translatable = ['name'];

    protected $fillable = ['fee', 'is_active', 'position'];

    protected function casts(): array
    {
        return ['fee' => 'decimal:2', 'is_active' => 'boolean'];
    }

    public function cities(): HasMany
    {
        return $this->hasMany(City::class, 'zone_id');
    }
}
