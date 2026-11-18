<?php

namespace App\Actions\Catalog;

use App\Models\DiagnosticPrice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Closes the vigente diagnostic price and opens a new version. */
class SetDiagnosticPriceAction
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function handle(array $data): DiagnosticPrice
    {
        $validFrom = isset($data['valid_from'])
            ? CarbonImmutable::parse((string) $data['valid_from'])
            : Date::now();
        $currency = (string) ($data['currency'] ?? config('support.currency'));

        return DB::transaction(static function () use ($data, $validFrom, $currency): DiagnosticPrice {
            DiagnosticPrice::query()
                ->where('is_active', true)
                ->where('currency', $currency)
                ->whereNull('valid_to')
                ->update(['valid_to' => $validFrom]);

            return DiagnosticPrice::query()->create([
                'price' => $data['price'],
                'currency' => $currency,
                'valid_from' => $validFrom,
                'valid_to' => null,
                'is_active' => true,
            ]);
        });
    }
}
