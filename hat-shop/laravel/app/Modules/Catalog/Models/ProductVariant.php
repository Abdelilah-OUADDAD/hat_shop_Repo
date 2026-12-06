<?php

namespace App\Modules\Catalog\Models;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Inventory\Models\InventoryLevel;
use Database\Factories\ProductVariantFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProductVariant extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = ['product_id', 'color_id', 'sku', 'head_circumference_cm', 'price_override', 'is_active'];

    protected function casts(): array
    {
        return [
            'head_circumference_cm' => 'decimal:1',
            'price_override' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(Color::class);
    }

    public function inventory(): HasOne
    {
        return $this->hasOne(InventoryLevel::class, 'variant_id');
    }

    /** No size means "adjustable": the storefront only shows a size when one exists. */
    public function isAdjustable(): bool
    {
        return $this->head_circumference_cm === null;
    }

    /** Unit price in MAD, as a decimal string. Requires the product relation to be loaded. */
    public function effectivePrice(): string
    {
        return $this->price_override ?? $this->product->base_price;
    }

    /** Can be bought right now: variant active, product published, switched on and not deleted. */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereHas('product', function (Builder $product): void {
            $product->where('status', ProductStatus::Published->value)->where('is_available', true);
        });
    }

    protected static function newFactory(): ProductVariantFactory
    {
        return ProductVariantFactory::new();
    }
}
