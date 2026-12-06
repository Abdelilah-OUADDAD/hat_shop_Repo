<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([ReferenceDataSeeder::class, AdminUserSeeder::class]);

        if (! app()->isProduction()) {
            $this->call(DemoCatalogSeeder::class);   // demo hats, stock and placeholder images: never in production
        }
    }
}
