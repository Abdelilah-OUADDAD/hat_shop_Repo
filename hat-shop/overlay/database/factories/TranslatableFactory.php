<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Base factory for models using spatie/laravel-translatable: array values for translatable attributes
 * are applied with setTranslations(), the package's documented API.
 */
abstract class TranslatableFactory extends Factory
{
    public function newModel(array $attributes = [])
    {
        $class = $this->modelName();
        $model = new $class;

        foreach ($attributes as $key => $value) {
            if (is_array($value) && in_array($key, $model->getTranslatableAttributes(), true)) {
                $model->setTranslations($key, $value);
            } else {
                $model->setAttribute($key, $value);
            }
        }

        return $model;
    }
}
