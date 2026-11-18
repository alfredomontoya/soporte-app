<?php

namespace App\Actions\Quotations;

use App\Exceptions\PricingException;
use App\Models\Quotation;
use App\QuotationStatus;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** Applies the quotation workflow and records every decision. */
class ChangeQuotationStatusAction
{
    public function __construct(private RedeemQuotationDiscountsAction $redeemDiscounts) {}

    /** @var array<string, array{from: string, to: string}> */
    private const TRANSITIONS = [
        'send' => ['from' => QuotationStatus::DRAFT->value, 'to' => QuotationStatus::SENT->value],
        'accept' => ['from' => QuotationStatus::SENT->value, 'to' => QuotationStatus::ACCEPTED->value],
        'reject' => ['from' => QuotationStatus::SENT->value, 'to' => QuotationStatus::REJECTED->value],
    ];

    public function handle(Quotation $quotation, string $action, int $userId, ?string $note = null): Quotation
    {
        $transition = self::TRANSITIONS[$action] ?? null;

        if ($transition === null) {
            throw new PricingException('Transición de cotización no válida.');
        }

        if ($quotation->status !== $transition['from']) {
            throw new PricingException('La cotización no está en el estado requerido para esta acción.');
        }

        $validUntil = $quotation->valid_until;

        if ($action === 'accept' && $validUntil !== null) {
            if (Date::parse((string) $validUntil)->isPast()) {
                throw new PricingException('La cotización ha vencido y no puede aceptarse.');
            }
        }

        return DB::transaction(function () use ($quotation, $transition, $action, $userId, $note): Quotation {
            $quotation->update([
                'status' => $transition['to'],
                'accepted_at' => $action === 'accept' ? Date::now() : $quotation->accepted_at,
                'approved_by' => $action === 'accept' ? $userId : $quotation->approved_by,
            ]);

            if (in_array($action, ['accept', 'reject'], true)) {
                $quotation->approvals()->create([
                    'approved_by' => $userId,
                    'decision' => $transition['to'],
                    'note' => $note,
                    'decided_at' => Date::now(),
                ]);
            }

            if ($action === 'accept') {
                $this->redeemDiscounts->handle($quotation->refresh());
            }

            return $quotation->refresh()->load(['items', 'approvals']);
        });
    }
}
