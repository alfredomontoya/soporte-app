<?php

namespace App\Services\Pricing;

use App\Exceptions\PricingException;
use App\Models\DiagnosticPrice;
use App\Models\Service;
use App\Models\ServicePrice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/** Finds the price row that was vigente at a given instant. */
class CatalogPriceResolver
{
    public function servicePrice(Service $service, ?CarbonImmutable $at = null): ServicePrice
    {
        $at ??= Date::now();

        $price = $service->prices()
            ->where('is_active', true)
            ->where('currency', config('support.currency'))
            ->where(static function ($query) use ($at): void {
                $query->where(static function ($nested) use ($at): void {
                    $nested->whereNull('valid_from')->orWhere('valid_from', '<=', $at);
                })->where(static function ($nested) use ($at): void {
                    $nested->whereNull('valid_to')->orWhere('valid_to', '>=', $at);
                });
            })
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();

        if (! $price instanceof ServicePrice) {
            throw new PricingException("No hay precio vigente para el servicio {$service->name}.");
        }

        return $price;
    }

    public function diagnosticPrice(?CarbonImmutable $at = null): DiagnosticPrice
    {
        $at ??= Date::now();

        $price = DiagnosticPrice::query()
            ->where('is_active', true)
            ->where('currency', config('support.currency'))
            ->where(static function ($query) use ($at): void {
                $query->where(static function ($nested) use ($at): void {
                    $nested->whereNull('valid_from')->orWhere('valid_from', '<=', $at);
                })->where(static function ($nested) use ($at): void {
                    $nested->whereNull('valid_to')->orWhere('valid_to', '>=', $at);
                });
            })
            ->orderByDesc('valid_from')
            ->orderByDesc('id')
            ->first();

        if (! $price instanceof DiagnosticPrice) {
            throw new PricingException('No hay precio vigente para el diagnóstico.');
        }

        return $price;
    }
}
