<?php

namespace App\Actions\Quotations;

use App\Data\QuotationCalculation;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\QuotationStatus;
use App\Services\Pricing\PricingSettings;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Persists a calculation as an immutable, versioned quotation with snapshots. */
class CreateQuotationAction
{
    public function __construct(private PricingSettings $settings) {}

    public function handle(
        ServiceRequest $request,
        QuotationCalculation $calculation,
        ?int $creatorId = null,
        ?string $notes = null,
    ): Quotation {
        return DB::transaction(function () use ($request, $calculation, $creatorId, $notes): Quotation {
            $version = ((int) $request->quotations()->max('version')) + 1;
            $validityDays = $this->settings->int(
                'quotation.validity_days',
                (int) config('support.pricing.quotation_validity_days'),
            );

            $quotation = $request->quotations()->create([
                'code' => $this->generateCode(),
                'customer_id' => $request->customer_id,
                'version' => $version,
                'status' => QuotationStatus::DRAFT->value,
                'currency' => (string) config('support.currency'),
                'subtotal' => $calculation->subtotal,
                'discount_total' => $calculation->discountTotal,
                'transport_total' => $calculation->transportTotal,
                'home_visit_total' => $calculation->homeVisitTotal,
                'tax_total' => $calculation->taxTotal,
                'total' => $calculation->total,
                'valid_until' => Date::now()->addDays($validityDays),
                'created_by' => $creatorId,
                'notes' => $notes,
                'calculation_snapshot' => $calculation->snapshot,
            ]);

            foreach ($calculation->items as $item) {
                $quotation->items()->create([
                    'concept_type' => $item['concept_type'],
                    'reference_id' => $item['reference_id'],
                    'description' => $item['description'],
                    'quantity' => $item['quantity'],
                    'unit_price_snapshot' => $item['unit_price_snapshot'],
                    'discount_amount' => $item['discount_amount'],
                    'total' => $item['total'],
                    'currency' => (string) config('support.currency'),
                ]);
            }

            return $quotation->load('items');
        });
    }

    private function generateCode(): string
    {
        do {
            $code = sprintf('COT-%d-%s', Date::now()->year, Str::upper(Str::random(6)));
        } while (Quotation::query()->where('code', $code)->exists());

        return $code;
    }
}
