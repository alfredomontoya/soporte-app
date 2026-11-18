<?php

namespace App\Data;

/** Outcome of applying promotions, a coupon and an authorized manual discount. */
readonly class DiscountResult
{
    /**
     * @param  array<int, float>  $lineDiscounts  Keyed by DiscountLine index.
     * @param  list<array{source: string, id: int|null, name: string, type: string, value: float, amount: float}>  $applied
     * @param  list<array{source: string, id: int|null, name: string, reason: string}>  $rejected
     */
    public function __construct(
        public float $total,
        public array $applied,
        public array $rejected,
        public array $lineDiscounts,
        public ?int $couponId = null,
        public float $manualDiscountAmount = 0.0,
        public ?string $manualDiscountReason = null,
        public ?int $manualDiscountAuthorizedBy = null,
    ) {}
}
