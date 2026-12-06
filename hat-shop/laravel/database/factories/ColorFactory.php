<?php

namespace Database\Factories;

use App\Modules\Catalog\Models\Color;

/** @extends TranslatableFactory<Color> */
class ColorFactory extends TranslatableFactory
{
    protected $model = Color::class;

    public function definition(): array
    {
        $name = 'Couleur '.fake()->unique()->numerify('########');

        return [
            'name' => ['fr' => $name, 'ar' => $name, 'en' => $name],
            'hex_code' => fake()->hexColor(),
            'is_active' => true,
        ];
    }
}
