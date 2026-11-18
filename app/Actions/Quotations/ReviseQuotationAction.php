<?php

namespace App\Actions\Quotations;

use App\Data\QuotationCalculationInput;
use App\Exceptions\PricingException;
use App\Models\Quotation;
use App\QuotationStatus;
use App\Services\Pricing\QuotationEngine;
use Illuminate\Support\Facades\DB;

/** Recalculates a quotation from the persisted input and issues the next version. */
class ReviseQuotationAction
{
    public function __construct(
        private QuotationEngine $engine,
        private CreateQuotationAction $createQuotation,
    ) {}

    public function handle(Quotation $quotation, ?int $creatorId = null): Quotation
    {
        if (in_array($quotation->status, [
            QuotationStatus::ACCEPTED->value,
            QuotationStatus::SUPERSEDED->value,
        ], true)) {
            throw new PricingException('Esta versión de la cotización no puede modificarse.');
        }

        $request = $quotation->request()->firstOrFail();
        $snapshot = $quotation->calculation_snapshot;
        $decodedSnapshot = is_string($snapshot) ? json_decode($snapshot, true) : $snapshot;
        $storedInput = is_array($decodedSnapshot) ? ($decodedSnapshot['input'] ?? null) : null;
        $input = QuotationCalculationInput::fromArray(
            $request,
            is_array($storedInput) ? $storedInput : [],
        );
        $calculation = $this->engine->calculate($input);

        return DB::transaction(function () use ($quotation, $request, $calculation, $creatorId): Quotation {
            $quotation->update(['status' => QuotationStatus::SUPERSEDED->value]);

            return $this->createQuotation->handle(
                $request,
                $calculation,
                $creatorId,
                $quotation->notes,
            );
        });
    }
}
