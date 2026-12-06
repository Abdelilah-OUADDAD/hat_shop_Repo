<?php

namespace App\Modules\Catalog\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Translatable\HasTranslations;

class ProductImage extends Model
{
    use HasTranslations;

    public array $translatable = ['alt'];

    protected $fillable = ['product_id', 'disk', 'path', 'mime', 'size_bytes', 'width', 'height', 'position', 'is_primary', 'processed_at'];

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'processed_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
