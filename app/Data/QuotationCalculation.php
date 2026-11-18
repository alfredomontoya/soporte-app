<?php

namespace App\Data;

/** Result of the centralized quotation engine. */
readonly class QuotationCalculation
{
    /**
     * @param  list<array{concept_type: string, reference_id: int|null, description: string, quantity: float, unit_price_snapshot: float, discount_amount: float, total: float}>  $items
     * @param  array<string, mixed>  $snapshot
     */
    public function __construct(
        public float $subtotal,
        public float $discountTotal,
        public float $transportTotal,
        public float $homeVisitTotal,
        public float $taxTotal,
        public float $total,
        public array $items,
        public array $snapshot,
        public ?int $couponId = null,
        public float $manualDiscountAmount = 0.0,
        public ?string $manualDiscountReason = null,
        public ?int $manualDiscountAuthorizedBy = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'subtotal' => $this->subtotal,
            'discount_total' => $this->discountTotal,
            'transport_total' => $this->transportTotal,
            'home_visit_total' => $this->homeVisitTotal,
            'tax_total' => $this->taxTotal,
            'total' => $this->total,
            'coupon_id' => $this->couponId,
            'manual_discount_amount' => $this->manualDiscountAmount,
            'manual_discount_reason' => $this->manualDiscountReason,
            'items' => $this->items,
            'snapshot' => $this->snapshot,
        ];
    }
}
