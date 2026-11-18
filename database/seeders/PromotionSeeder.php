<?php

namespace Database\Seeders;

use App\DiscountScope;
use App\DiscountType;
use App\Models\Combo;
use App\Models\Coupon;
use App\Models\Modality;
use App\Models\Promotion;
use App\Models\Service;
use Illuminate\Database\Seeder;

/** Seeds a small, demonstrative marketing catalogue for Phase 3. */
class PromotionSeeder extends Seeder
{
    public function run(): void
    {
        $laptop = Service::query()->where('slug', 'Mantenimiento de laptop')->first();
        $cleaning = Service::query()->where('slug', 'Limpieza interna de PC')->first();
        $printer = Service::query()->where('slug', 'Configuracion de impresora')->first();
        $modalityIds = Modality::query()->pluck('id')->all();

        if ($laptop instanceof Service) {
            $promotion = Promotion::firstOrCreate(
                ['code' => 'PROMO-LAPTOP10'],
                [
                    'name' => '10% en mantenimiento de laptops',
                    'description' => 'Descuento porcentual sobre el mantenimiento preventivo de laptops.',
                    'discount_type' => DiscountType::PERCENT->value,
                    'discount_value' => 10,
                    'applies_to' => DiscountScope::SERVICE->value,
                    'max_discount_amount' => 50,
                    'is_cumulative' => false,
                    'is_active' => true,
                ],
            );

            $promotion->services()->syncWithoutDetaching([$laptop->id]);
        }

        Promotion::firstOrCreate(
            ['code' => 'PROMO-GLOBAL5'],
            [
                'name' => '5% de descuento general',
                'description' => 'Descuento global acumulable durante la temporada de lanzamiento.',
                'discount_type' => DiscountType::PERCENT->value,
                'discount_value' => 5,
                'applies_to' => DiscountScope::ALL->value,
                'starts_at' => now()->subDay(),
                'ends_at' => now()->addMonths(3),
                'is_cumulative' => true,
                'is_active' => true,
            ],
        );

        if ($cleaning instanceof Service && $printer instanceof Service) {
            $combo = Combo::firstOrCreate(
                ['slug' => 'combo-oficina'],
                [
                    'name' => 'Combo oficina',
                    'description' => 'Mantenimiento de computadora y configuración de impresora.',
                    'individual_price' => 200,
                    'promotional_price' => 170,
                    'discount_amount' => 30,
                    'is_active' => true,
                ],
            );

            $combo->services()->syncWithoutDetaching([
                $cleaning->id => ['quantity' => 1],
                $printer->id => ['quantity' => 1],
            ]);

            if ($modalityIds !== []) {
                $combo->modalities()->syncWithoutDetaching($modalityIds);
            }
        }

        $coupon = Coupon::firstOrCreate(
            ['code' => 'BIENVENIDO10'],
            [
                'description' => 'Cupón de bienvenida para nuevos clientes.',
                'discount_type' => DiscountType::PERCENT->value,
                'discount_value' => 10,
                'max_discount_amount' => 80,
                'min_amount' => 100,
                'max_uses' => 100,
                'uses_per_customer' => 1,
                'is_cumulative' => false,
                'is_active' => true,
            ],
        );

        $couponServiceIds = array_values(array_filter([
            $laptop?->id,
            $cleaning?->id,
            $printer?->id,
        ]));

        if ($couponServiceIds !== []) {
            $coupon->services()->syncWithoutDetaching($couponServiceIds);
        }
    }
}
