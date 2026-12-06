<?php

namespace App\Modules\Inventory\Models;

use App\Modules\Catalog\Models\ProductVariant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One row per variant: this row is the lock target for every stock operation.
 * `available` is a PostgreSQL generated column (on_hand - reserved): it is read-only here.
 */
class InventoryLevel extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'variant_id';

    public $incrementing = false;

    protected $keyType = 'int';

    protected $fillable = ['variant_id', 'on_hand', 'reserved'];

    protected function casts(): array
    {
        return ['on_hand' => 'integer', 'reserved' => 'integer', 'available' => 'integer'];
    }

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'variant_id');
    }
}
