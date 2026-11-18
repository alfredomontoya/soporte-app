<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolesAndPermissionsSeeder::class,
            CatalogSeeder::class,
            PromotionSeeder::class,
            BranchSeeder::class,
            QuickResponseSeeder::class,
        ]);

        // Demo accounts are deliberately local-only to avoid shipping known credentials.
        if (app()->isLocal()) {
            $this->call(DemoUsersSeeder::class);
        }
    }
}
