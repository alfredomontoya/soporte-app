<?php

namespace Database\Seeders;

use App\ChannelType;
use App\ModalityType;
use App\Models\Channel;
use App\Models\DiagnosticPrice;
use App\Models\Modality;
use App\Models\PricingSetting;
use App\Models\Service;
use App\Models\ServiceCategory;
use App\Models\ServicePrice;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/** Seeds the immutable catalogue defaults required by the first three phases. */
class CatalogSeeder extends Seeder
{
    public function run(): void
    {
        $categories = [
            'Computadoras de escritorio',
            'Laptops',
            'Impresoras',
            'Redes y conectividad',
            'Software',
            'Otros servicios',
        ];

        foreach ($categories as $index => $name) {
            ServiceCategory::firstOrCreate(
                ['slug' => Str::slug($name)],
                ['name' => $name, 'sort_order' => $index + 1, 'is_active' => true],
            );
        }

        $modalities = [
            ModalityType::BRANCH->value => 'Sucursal',
            ModalityType::PICKUP->value => 'Recojo del equipo',
            ModalityType::HOME->value => 'Servicio a domicilio',
        ];

        foreach ($modalities as $code => $name) {
            Modality::firstOrCreate(['code' => $code], ['name' => $name, 'is_active' => true]);
        }

        foreach (ChannelType::cases() as $channel) {
            Channel::firstOrCreate(
                ['code' => $channel->value],
                ['name' => ucfirst($channel->value), 'is_active' => true],
            );
        }

        $settings = [
            'transport.rate_per_km' => config('support.pricing.rate_per_km'),
            'transport.minimum' => config('support.pricing.minimum_transport'),
            'transport.home_visit_charge' => config('support.pricing.home_visit_charge'),
            'transport.max_distance_km' => config('support.pricing.max_distance_km'),
            'transport.billable_trips' => config('support.pricing.billable_trips'),
            'transport.return_included' => config('support.pricing.pickup_return_included'),
            'quotation.validity_days' => config('support.pricing.quotation_validity_days'),
            'tax.rate' => config('support.pricing.tax_rate'),
            'discount.percent' => config('support.pricing.discount_percent'),
            'discount.fixed' => config('support.pricing.discount_fixed'),
        ];

        foreach ($settings as $key => $value) {
            PricingSetting::firstOrCreate(
                ['key' => $key],
                ['value' => ['value' => $value], 'description' => 'Default value from config/support.php'],
            );
        }

        $this->seedServices();
    }

    /** A small demonstrative catalogue; administrators can edit it afterwards. */
    private function seedServices(): void
    {
        $services = [
            ['Laptops', 'Mantenimiento preventivo de laptop', 'Mantenimiento de laptop', 120],
            ['Computadoras de escritorio', 'Limpieza interna de computadora', 'Limpieza interna de PC', 80],
            ['Impresoras', 'Configuración de impresora', 'Configuracion de impresora', 60],
        ];

        foreach ($services as [$categoryName, $serviceName, $slug, $price]) {
            $category = ServiceCategory::query()->where('name', $categoryName)->firstOrFail();

            $service = Service::firstOrCreate(
                ['slug' => $slug],
                [
                    'service_category_id' => $category->id,
                    'name' => $serviceName,
                    'description' => "Servicio de {$serviceName}",
                    'estimated_duration_minutes' => 60,
                    'is_active' => true,
                ],
            );

            foreach (Modality::query()->pluck('id') as $modalityId) {
                $service->modalities()->syncWithoutDetaching([$modalityId]);
            }

            ServicePrice::firstOrCreate(
                ['service_id' => $service->id, 'price' => $price],
                [
                    'currency' => config('support.currency'),
                    'valid_from' => now()->startOfDay(),
                    'is_active' => true,
                ],
            );
        }

        DiagnosticPrice::firstOrCreate(
            ['price' => 50],
            [
                'currency' => config('support.currency'),
                'valid_from' => now()->startOfDay(),
                'is_active' => true,
            ],
        );
    }
}
