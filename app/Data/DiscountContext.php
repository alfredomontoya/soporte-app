<?php

namespace App\Data;

use Carbon\CarbonImmutable;

/** Backend-owned context used to resolve every applicable discount. */
readonly class DiscountContext
{
    /**
     * @param  list<DiscountLine>  $lines
     */
    public function __construct(
        public int $customerId,
        public CarbonImmutable $calculatedAt,
        public array $lines,
        public ?int $modalityId = null,
        public ?string $couponCode = null,
        public ?float $manualDiscountAmount = null,
        public ?string $manualDiscountReason = null,
        public ?int $manualDiscountAuthorizedBy = null,
    ) {}
}
