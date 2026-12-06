<?php

namespace App\Modules\Orders\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Purchase-time snapshot. Names hold every language, e.g. {"fr": "...", "ar": "...", "en": "..."}. */
class OrderItem extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'product_name' => 'array',
            'color_name' => 'array',
            'attributes' => 'array',
            'head_circumference_cm' => 'decimal:1',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'quantity' => 'integer',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    /** Localized name from the snapshot, falling back to the default language. */
    public function productNameFor(string $locale): string
    {
        return $this->product_name[$locale] ?? $this->product_name[config('shop.default_locale')] ?? (string) reset($this->product_name);
    }
}
