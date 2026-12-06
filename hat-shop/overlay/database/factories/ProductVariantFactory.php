<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\Color;
use App\Modules\Catalog\Models\Product;
use App\Modules\Catalog\Models\ProductVariant;
use App\Modules\Inventory\Services\StockAdjustmentService;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<ProductVariant> */
class ProductVariantFactory extends Factory
{
    protected $model = ProductVariant::class;

    public function definition(): array
    {
        return [
            'product_id' => Product::factory(),
            'color_id' => Color::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('HAT-????-####')),
            'head_circumference_cm' => fake()->unique()->randomFloat(1, 40, 70),
            'price_override' => null,
            'is_active' => true,
        ];
    }

    public function adjustable(): static
    {
        return $this->state(['head_circumference_cm' => null]);
    }

    /** Creates the inventory row (and its initial_stock movement) right after the variant. */
    public function withStock(int $quantity): static
    {
        return $this->afterCreating(function (ProductVariant $variant) use ($quantity): void {
            app(StockAdjustmentService::class)->initialStock($variant->id, $quantity);
        });
    }
}
