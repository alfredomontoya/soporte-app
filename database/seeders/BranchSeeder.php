<?php

namespace Database\Seeders;

use App\Models\Branch;
use Illuminate\Database\Seeder;

/** Seeds the main branch used as the default transport origin. */
class BranchSeeder extends Seeder
{
    public function run(): void
    {
        Branch::query()->firstOrCreate(
            ['code' => 'CENTRAL'],
            [
                'name' => 'Sucursal Central',
                'address' => 'Av. Principal #100',
                'city' => 'Santa Cruz de la Sierra',
                'latitude' => config('support.pricing.branch_latitude'),
                'longitude' => config('support.pricing.branch_longitude'),
                'opening_hours' => 'Lun-Vie 08:00-18:00, Sab 08:00-12:00',
                'is_active' => true,
            ],
        );
    }
}
