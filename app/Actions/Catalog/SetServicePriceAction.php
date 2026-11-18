<?php

namespace App\Actions\Catalog;

use App\Models\Service;
use App\Models\ServicePrice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Closes the vigente price row and opens a new version without rewriting history. */
class SetServicePriceAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(Service $service, array $data): ServicePrice
    {
        $validFrom = isset($data['valid_from'])
            ? CarbonImmutable::parse((string) $data['valid_from'])
            : Date::now();
        $currency = (string) ($data['currency'] ?? config('support.currency'));

        return DB::transaction(static function () use ($service, $data, $validFrom, $currency): ServicePrice {
            $service->prices()
                ->where('is_active', true)
                ->where('currency', $currency)
                ->whereNull('valid_to')
                ->update(['valid_to' => $validFrom]);

            return $service->prices()->create([
                'price' => $data['price'],
                'currency' => $currency,
                'valid_from' => $validFrom,
                'valid_to' => null,
                'is_active' => true,
            ]);
        });
    }
}
