<?php

namespace App\Data;

/** One discountable service line fed to the discount engine. */
readonly class DiscountLine
{
    public function __construct(
        public int $index,
        public int $serviceId,
        public ?int $categoryId,
        public float $quantity,
        public float $unitPrice,
    ) {}

    public function total(): float
    {
        return round($this->unitPrice * $this->quantity, 2);
    }
}
