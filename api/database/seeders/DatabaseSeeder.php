<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Les comptes de démonstration ne sont jamais créés en production.
        if (! app()->isProduction()) {
            $this->call(DemoSeeder::class);
        }
    }
}
