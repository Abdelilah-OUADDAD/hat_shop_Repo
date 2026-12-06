<?php

namespace Database\Factories;

use App\Modules\Catalog\Enums\ProductStatus;
use App\Modules\Catalog\Models\Category;
use App\Modules\Catalog\Models\Product;

/** @extends TranslatableFactory<Product> */
class ProductFactory extends TranslatableFactory
{
    protected $model = Product::class;

    public function definition(): array
    {
        $name = 'Chapeau '.fake()->unique()->numerify('Modele ######');

        return [
            'category_id' => Category::factory(),
            'slug' => str($name)->slug()->append('-', fake()->unique()->numerify('####'))->toString(),
            'name' => ['fr' => $name, 'ar' => 'قبعة '.$name, 'en' => 'Hat '.$name],
            'description' => ['fr' => fake()->sentence(), 'ar' => fake()->sentence(), 'en' => fake()->sentence()],
            'base_price' => fake()->randomFloat(2, 49, 399),
            'status' => ProductStatus::Published->value,
            'is_available' => true,
            'published_at' => now(),
        ];
    }

    public function draft(): static
    {
        return $this->state(['status' => ProductStatus::Draft->value, 'published_at' => null]);
    }
}
