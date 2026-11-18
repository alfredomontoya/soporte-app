<?php

namespace App\Services\Pricing;

use App\Contracts\DistanceProvider;
use App\Data\QuotationCalculation;
use App\Data\QuotationCalculationInput;
use App\Exceptions\DistanceProviderException;
use App\Exceptions\PricingException;
use App\ModalityType;
use App\Models\AdditionalCharge;
use App\Models\CustomerAddress;
use App\Models\Modality;
use App\Models\Service;
use Illuminate\Support\Facades\Date;

/** Single source of truth for every quotation amount. */
class QuotationEngine
{
    public function __construct(
        private DistanceProvider $distanceProvider,
        private CatalogPriceResolver $priceResolver,
        private PricingSettings $settings,
    ) {}

    public function calculate(QuotationCalculationInput $input): QuotationCalculation
    {
        $calculatedAt = $input->calculatedAt ?? Date::now();
        $currency = (string) config('support.currency');
        $modality = $input->request->modality()->first();

        if (! $modality instanceof Modality) {
            throw new PricingException('La solicitud no tiene una modalidad válida.');
        }

        if ($input->services === [] && ! $input->includeDiagnostic) {
            throw new PricingException('La cotización debe incluir al menos un servicio o el diagnóstico.');
        }

        $serviceIds = array_column($input->services, 'service_id');
        $services = Service::query()
            ->whereIn('id', $serviceIds)
            ->with('modalities')
            ->get()
            ->keyBy('id');

        /** @var list<array{concept_type: string, reference_id: int|null, description: string, quantity: float, unit_price_snapshot: float, discount_amount: float, total: float}> $items */
        $items = [];

        foreach ($input->services as $line) {
            $service = $services->get($line['service_id']);

            if (! $service instanceof Service || ! $service->is_active) {
                throw new PricingException('Uno de los servicios seleccionados no está disponible.');
            }

            $allowed = $service->modalities->contains(
                fn (Modality $available): bool => $available->id === $modality->id,
            );

            if (! $allowed) {
                throw new PricingException("El servicio {$service->name} no está disponible en la modalidad seleccionada.");
            }

            $price = $this->priceResolver->servicePrice($service, $calculatedAt);
            $unitPrice = round((float) $price->price, 2);
            $total = round($unitPrice * $line['quantity'], 2);

            $items[] = [
                'concept_type' => 'service',
                'reference_id' => $service->id,
                'description' => $service->name,
                'quantity' => (float) $line['quantity'],
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $total,
            ];
        }

        if ($input->includeDiagnostic) {
            $diagnosticPrice = $this->priceResolver->diagnosticPrice($calculatedAt);
            $unitPrice = round((float) $diagnosticPrice->price, 2);

            $items[] = [
                'concept_type' => 'diagnostic',
                'reference_id' => $diagnosticPrice->id,
                'description' => 'Diagnóstico técnico independiente',
                'quantity' => 1.0,
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $unitPrice,
            ];
        }

        $charges = AdditionalCharge::query()
            ->whereIn('code', $input->additionalChargeCodes)
            ->where('is_active', true)
            ->where('currency', $currency)
            ->get()
            ->keyBy('code');

        foreach ($input->additionalChargeCodes as $code) {
            $charge = $charges->get($code);

            if (! $charge instanceof AdditionalCharge) {
                throw new PricingException("El cargo adicional {$code} no está disponible.");
            }

            $unitPrice = round((float) $charge->amount, 2);

            $items[] = [
                'concept_type' => 'additional_charge',
                'reference_id' => $charge->id,
                'description' => $charge->name,
                'quantity' => 1.0,
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $unitPrice,
            ];
        }

        $subtotal = round(array_sum(array_column($items, 'total')), 2);
        $discountPercent = max(0.0, min(100.0, $this->settings->float('discount.percent', (float) config('support.pricing.discount_percent'))));
        $discountFixed = max(0.0, $this->settings->float('discount.fixed', (float) config('support.pricing.discount_fixed')));
        $percentAmount = round($subtotal * $discountPercent / 100, 2);
        $discountTotal = round(min($subtotal, $percentAmount + $discountFixed), 2);
        $accumulatedDiscount = 0.0;
        $lastIndex = count($items) - 1;

        foreach ($items as $index => $item) {
            if ($subtotal <= 0.0) {
                break;
            }

            $itemDiscount = $index === $lastIndex
                ? round($discountTotal - $accumulatedDiscount, 2)
                : round($discountTotal * $item['total'] / $subtotal, 2);
            $itemDiscount = round(min(max($itemDiscount, 0.0), $item['total']), 2);
            $accumulatedDiscount = round($accumulatedDiscount + $itemDiscount, 2);
            $items[$index]['discount_amount'] = $itemDiscount;
        }

        $distanceKm = null;
        $distanceSource = null;
        $billableTrips = 0;
        $ratePerKm = null;
        $minimumTransport = null;
        $transportTotal = 0.0;
        $homeVisitTotal = 0.0;

        if ($modality->code !== ModalityType::BRANCH->value) {
            $resolvedDistance = $this->resolveDistance($input);
            $distanceKm = $resolvedDistance['distance'];
            $distanceSource = $resolvedDistance['source'];
            $maxDistance = $this->settings->float('transport.max_distance_km', (float) config('support.pricing.max_distance_km'));

            if ($distanceKm > $maxDistance) {
                throw new PricingException('La distancia supera la cobertura configurada.');
            }

            $ratePerKm = $this->settings->float('transport.rate_per_km', (float) config('support.pricing.rate_per_km'));
            $minimumTransport = $this->settings->float('transport.minimum', (float) config('support.pricing.minimum_transport'));
            $billableTrips = $this->settings->int('transport.billable_trips', (int) config('support.pricing.billable_trips'));

            if ($modality->code === ModalityType::PICKUP->value
                && ! $this->settings->bool('transport.return_included', (bool) config('support.pricing.pickup_return_included'))) {
                $billableTrips = 1;
            }

            $transportTotal = round(max($minimumTransport, $ratePerKm * $distanceKm) * $billableTrips, 2);

            $items[] = [
                'concept_type' => 'transport',
                'reference_id' => null,
                'description' => sprintf('Transporte (%.2f km x %d trayecto(s))', $distanceKm, $billableTrips),
                'quantity' => 1.0,
                'unit_price_snapshot' => $transportTotal,
                'discount_amount' => 0.0,
                'total' => $transportTotal,
            ];

            if ($modality->code === ModalityType::HOME->value) {
                $homeVisitTotal = $this->settings->float('transport.home_visit_charge', (float) config('support.pricing.home_visit_charge'));

                $items[] = [
                    'concept_type' => 'home_visit',
                    'reference_id' => null,
                    'description' => 'Cargo de atención a domicilio',
                    'quantity' => 1.0,
                    'unit_price_snapshot' => $homeVisitTotal,
                    'discount_amount' => 0.0,
                    'total' => $homeVisitTotal,
                ];
            }
        }

        $taxRate = max(0.0, $this->settings->float('tax.rate', (float) config('support.pricing.tax_rate')));
        $taxableBase = round($subtotal - $discountTotal + $transportTotal + $homeVisitTotal, 2);
        $taxTotal = round($taxableBase * $taxRate / 100, 2);

        return new QuotationCalculation(
            subtotal: $subtotal,
            discountTotal: $discountTotal,
            transportTotal: $transportTotal,
            homeVisitTotal: $homeVisitTotal,
            taxTotal: $taxTotal,
            total: round($taxableBase + $taxTotal, 2),
            items: $items,
            snapshot: [
                'input' => $input->toArray(),
                'modality' => ['id' => $modality->id, 'code' => $modality->code, 'name' => $modality->name],
                'distance_km' => $distanceKm,
                'distance_source' => $distanceSource,
                'distance_provider' => $distanceSource === 'provider' ? $this->distanceProvider::class : null,
                'billable_trips' => $billableTrips,
                'rate_per_km' => $ratePerKm,
                'minimum_transport' => $minimumTransport,
                'home_visit_charge' => $homeVisitTotal,
                'tax_rate' => $taxRate,
                'discount_percent' => $discountPercent,
                'discount_fixed' => $discountFixed,
                'currency' => $currency,
                'calculated_at' => $calculatedAt->toIso8601String(),
            ],
        );
    }

    /**
     * @return array{distance: float, source: string|null}
     */
    private function resolveDistance(QuotationCalculationInput $input): array
    {
        if ($input->manualDistanceKm !== null) {
            return [
                'distance' => max(0.0, round($input->manualDistanceKm, 2)),
                'source' => 'manual',
            ];
        }

        $recordedDistance = $input->request->distance_km;

        if ($recordedDistance !== null) {
            return [
                'distance' => max(0.0, round((float) $recordedDistance, 2)),
                'source' => 'request',
            ];
        }

        $address = $input->request->address()->first();

        if (! $address instanceof CustomerAddress
            || $address->latitude === null
            || $address->longitude === null) {
            throw new PricingException('Se requiere una distancia manual autorizada o una dirección con coordenadas.');
        }

        try {
            $distance = $this->distanceProvider->distanceInKm(
                (float) config('support.pricing.branch_latitude'),
                (float) config('support.pricing.branch_longitude'),
                (float) $address->latitude,
                (float) $address->longitude,
            );
        } catch (DistanceProviderException $exception) {
            throw new PricingException(
                'No se pudo obtener la distancia real; se requiere una distancia manual autorizada.',
                0,
                $exception,
            );
        }

        return ['distance' => $distance, 'source' => 'provider'];
    }
}
