<?php

namespace App\Services\Pricing;

use App\Contracts\DistanceProvider;
use App\Data\DiscountContext;
use App\Data\DiscountLine;
use App\Data\QuotationCalculation;
use App\Data\QuotationCalculationInput;
use App\Exceptions\DistanceProviderException;
use App\Exceptions\PricingException;
use App\ModalityType;
use App\Models\AdditionalCharge;
use App\Models\Branch;
use App\Models\Combo;
use App\Models\ComboItem;
use App\Models\CustomerAddress;
use App\Models\Modality;
use App\Models\Service;
use App\Models\ServicePrice;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;

/** Single source of truth for every quotation amount. */
class QuotationEngine
{
    public function __construct(
        private DistanceProvider $distanceProvider,
        private CatalogPriceResolver $priceResolver,
        private PricingSettings $settings,
        private DiscountEngine $discountEngine,
    ) {}

    public function calculate(QuotationCalculationInput $input): QuotationCalculation
    {
        $calculatedAt = $input->calculatedAt ?? Date::now();
        $currency = (string) config('support.currency');
        $modality = $input->request->modality()->first();
        $branch = $input->request->branch()->first();

        if (! $modality instanceof Modality) {
            throw new PricingException('La solicitud no tiene una modalidad válida.');
        }

        if ($input->services === [] && $input->comboIds === [] && ! $input->includeDiagnostic) {
            throw new PricingException('La cotización debe incluir al menos un servicio, un combo o el diagnóstico.');
        }

        $serviceIds = array_column($input->services, 'service_id');
        $services = Service::query()
            ->whereIn('id', $serviceIds)
            ->with('modalities')
            ->get()
            ->keyBy('id');
        $prices = $this->priceResolver->servicePrices(array_values($services->all()), $calculatedAt);

        /** @var list<array{concept_type: string, reference_id: int|null, description: string, quantity: float, unit_price_snapshot: float, discount_amount: float, total: float}> $items */
        $items = [];
        /** @var list<DiscountLine> $discountLines */
        $discountLines = [];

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

            $price = $prices->get($service->id);

            if (! $price instanceof ServicePrice) {
                throw new PricingException("No hay precio vigente para el servicio {$service->name}.");
            }

            $unitPrice = round((float) $price->price, 2);
            $total = round($unitPrice * $line['quantity'], 2);
            $itemIndex = count($items);

            $items[] = [
                'concept_type' => 'service',
                'reference_id' => $service->id,
                'description' => $service->name,
                'quantity' => (float) $line['quantity'],
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $total,
            ];

            $discountLines[] = new DiscountLine(
                index: $itemIndex,
                serviceId: $service->id,
                categoryId: $service->service_category_id,
                quantity: (float) $line['quantity'],
                unitPrice: $unitPrice,
            );
        }

        $comboSnapshot = $this->appendCombos($input, $modality, $calculatedAt, $items);

        if ($input->includeDiagnostic) {
            $diagnosticPrice = $this->priceResolver->diagnosticPrice($calculatedAt);
            $unitPrice = round((float) $diagnosticPrice->price, 2);
            $itemIndex = count($items);

            $items[] = [
                'concept_type' => 'diagnostic',
                'reference_id' => $diagnosticPrice->id,
                'description' => 'Diagnóstico técnico independiente',
                'quantity' => 1.0,
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $unitPrice,
            ];

            $discountLines[] = new DiscountLine($itemIndex, 0, null, 1.0, $unitPrice);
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
            $itemIndex = count($items);

            $items[] = [
                'concept_type' => 'additional_charge',
                'reference_id' => $charge->id,
                'description' => $charge->name,
                'quantity' => 1.0,
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $unitPrice,
            ];

            $discountLines[] = new DiscountLine($itemIndex, 0, null, 1.0, $unitPrice);
        }

        $subtotal = round(array_sum(array_column($items, 'total')), 2);

        $discount = $this->discountEngine->calculate(new DiscountContext(
            customerId: $input->request->customer_id,
            calculatedAt: $calculatedAt,
            lines: $discountLines,
            modalityId: $modality->id,
            couponCode: $input->couponCode,
            manualDiscountAmount: $input->manualDiscountAmount,
            manualDiscountReason: $input->manualDiscountReason,
            manualDiscountAuthorizedBy: $this->authorizedUserId($input->manualDiscountAuthorizedBy),
        ));

        /** @var list<array{concept_type: string, reference_id: int|null, description: string, quantity: float, unit_price_snapshot: float, discount_amount: float, total: float}> $discountedItems */
        $discountedItems = [];

        foreach ($items as $itemIndex => $item) {
            $item['discount_amount'] = round($discount->lineDiscounts[$itemIndex] ?? 0.0, 2);
            $discountedItems[] = $item;
        }

        $items = $discountedItems;
        $discountTotal = $discount->total;

        $distanceKm = null;
        $distanceSource = null;
        $billableTrips = 0;
        $ratePerKm = null;
        $minimumTransport = null;
        $transportTotal = 0.0;
        $homeVisitTotal = 0.0;

        if ($modality->code !== ModalityType::BRANCH->value) {
            $resolvedDistance = $this->resolveDistance($input, $branch);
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
                'branch' => $branch instanceof Branch
                    ? [
                        'id' => $branch->id,
                        'code' => $branch->code,
                        'name' => $branch->name,
                        'address' => $branch->address,
                        'latitude' => (float) $branch->latitude,
                        'longitude' => (float) $branch->longitude,
                    ]
                    : null,
                'combos' => $comboSnapshot,
                'discounts' => [
                    'applied' => $discount->applied,
                    'rejected' => $discount->rejected,
                    'coupon_id' => $discount->couponId,
                    'manual_amount' => $discount->manualDiscountAmount,
                ],
                'distance_km' => $distanceKm,
                'distance_source' => $distanceSource,
                'distance_provider' => $distanceSource === 'provider' ? $this->distanceProvider::class : null,
                'billable_trips' => $billableTrips,
                'rate_per_km' => $ratePerKm,
                'minimum_transport' => $minimumTransport,
                'home_visit_charge' => $homeVisitTotal,
                'tax_rate' => $taxRate,
                'currency' => $currency,
                'calculated_at' => $calculatedAt->toIso8601String(),
            ],
            couponId: $discount->couponId,
            manualDiscountAmount: $discount->manualDiscountAmount,
            manualDiscountReason: $discount->manualDiscountReason,
            manualDiscountAuthorizedBy: $discount->manualDiscountAuthorizedBy,
        );
    }

    /**
     * @param  list<array{concept_type: string, reference_id: int|null, description: string, quantity: float, unit_price_snapshot: float, discount_amount: float, total: float}>  $items
     * @return list<array<string, mixed>>
     */
    private function appendCombos(
        QuotationCalculationInput $input,
        Modality $modality,
        CarbonImmutable $calculatedAt,
        array &$items,
    ): array {
        $comboIds = array_values(array_unique($input->comboIds));

        if ($comboIds === []) {
            return [];
        }

        $combos = Combo::query()
            ->whereIn('id', $comboIds)
            ->with(['modalities:id', 'items.service:id,name'])
            ->get()
            ->keyBy('id');

        $snapshot = [];

        foreach ($comboIds as $comboId) {
            $combo = $combos->get($comboId);

            if (! $combo instanceof Combo || ! $combo->isActiveAt($calculatedAt)) {
                throw new PricingException('Uno de los combos seleccionados no está disponible.');
            }

            if ($combo->modalities->isNotEmpty()
                && ! $combo->modalities->contains(fn (Modality $available): bool => $available->id === $modality->id)) {
                throw new PricingException("El combo {$combo->name} no está disponible en la modalidad seleccionada.");
            }

            $unitPrice = round((float) $combo->promotional_price, 2);

            $items[] = [
                'concept_type' => 'combo',
                'reference_id' => $combo->id,
                'description' => $combo->name,
                'quantity' => 1.0,
                'unit_price_snapshot' => $unitPrice,
                'discount_amount' => 0.0,
                'total' => $unitPrice,
            ];

            $snapshot[] = [
                'id' => $combo->id,
                'name' => $combo->name,
                'individual_price' => (float) $combo->individual_price,
                'promotional_price' => $unitPrice,
                'services' => $combo->items
                    ->map(static fn (ComboItem $item): array => [
                        'service_id' => $item->service_id,
                        'name' => $item->service?->name,
                        'quantity' => (int) $item->quantity,
                    ])
                    ->values()
                    ->all(),
            ];
        }

        return $snapshot;
    }

    private function authorizedUserId(?int $userId): ?int
    {
        if ($userId === null) {
            return null;
        }

        $user = User::query()->find($userId);

        return $user instanceof User && $user->can('approve quotations') ? $user->id : null;
    }

    /**
     * @return array{distance: float, source: string|null}
     */
    private function resolveDistance(QuotationCalculationInput $input, ?Branch $branch = null): array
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

        // The request branch is the origin when multi-branch data exists;
        // the environment coordinates remain the single-branch fallback.
        $originLatitude = $branch instanceof Branch
            ? (float) $branch->latitude
            : (float) config('support.pricing.branch_latitude');
        $originLongitude = $branch instanceof Branch
            ? (float) $branch->longitude
            : (float) config('support.pricing.branch_longitude');

        try {
            $distance = $this->distanceProvider->distanceInKm(
                $originLatitude,
                $originLongitude,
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
