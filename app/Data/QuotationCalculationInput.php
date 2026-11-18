<?php

namespace App\Data;

use App\Models\ServiceRequest;
use Carbon\CarbonImmutable;

/** Backend-owned input for a quotation; amounts are never supplied by the caller. */
readonly class QuotationCalculationInput
{
    /**
     * @param  list<array{service_id: int, quantity: int}>  $services
     * @param  list<string>  $additionalChargeCodes
     */
    public function __construct(
        public ServiceRequest $request,
        public array $services,
        public bool $includeDiagnostic = false,
        public ?float $manualDistanceKm = null,
        public array $additionalChargeCodes = [],
        public ?CarbonImmutable $calculatedAt = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'service_request_id' => $this->request->id,
            'services' => $this->services,
            'include_diagnostic' => $this->includeDiagnostic,
            'manual_distance_km' => $this->manualDistanceKm,
            'additional_charge_codes' => $this->additionalChargeCodes,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(ServiceRequest $request, array $data): self
    {
        $services = [];

        foreach (is_array($data['services'] ?? null) ? $data['services'] : [] as $line) {
            if (! is_array($line) || ! isset($line['service_id'], $line['quantity'])) {
                continue;
            }

            $services[] = [
                'service_id' => (int) $line['service_id'],
                'quantity' => (int) $line['quantity'],
            ];
        }

        $chargeCodes = [];

        foreach (is_array($data['additional_charge_codes'] ?? null) ? $data['additional_charge_codes'] : [] as $code) {
            if (is_string($code) && $code !== '') {
                $chargeCodes[] = $code;
            }
        }

        $manualDistance = $data['manual_distance_km'] ?? null;

        return new self(
            request: $request,
            services: $services,
            includeDiagnostic: (bool) ($data['include_diagnostic'] ?? false),
            manualDistanceKm: is_numeric($manualDistance) ? (float) $manualDistance : null,
            additionalChargeCodes: $chargeCodes,
        );
    }
}
