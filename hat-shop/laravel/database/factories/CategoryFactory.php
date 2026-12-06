<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\Category;

/** @extends TranslatableFactory<Category> */
class CategoryFactory extends TranslatableFactory
{
    protected $model = Category::class;

    public function definition(): array
    {
        $word = 'categorie'.fake()->unique()->numerify('######');

        return [
            'slug' => $word.'-'.fake()->unique()->numerify('####'),
            'name' => ['fr' => ucfirst($word), 'ar' => 'فئة '.$word, 'en' => ucfirst($word)],
            'position' => 0,
            'is_active' => true,
        ];
    }
}
