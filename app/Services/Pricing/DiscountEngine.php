<?php

namespace App\Services\Pricing;

use App\Data\DiscountContext;
use App\Data\DiscountLine;
use App\Data\DiscountResult;
use App\DiscountScope;
use App\DiscountType;
use App\Models\Coupon;
use App\Models\Promotion;
use Illuminate\Support\Collection;

/**
 * Resolves promotions, coupons and manual discounts without trusting caller amounts.
 *
 * Rules are applied in a deterministic order: promotions (by id), then the coupon,
 * then the authorized manual discount. Non-cumulative rules are skipped once another
 * discount has been applied, and every rule is capped by the global discount ceiling.
 */
class DiscountEngine
{
    public function __construct(private PricingSettings $settings) {}

    public function calculate(DiscountContext $context): DiscountResult
    {
        $lines = $context->lines;
        $subtotal = round(array_sum(array_map(
            static fn (DiscountLine $line): float => $line->total(),
            $lines,
        )), 2);

        $capacity = $this->globalCapacity($subtotal);
        $remaining = [];
        $lineDiscounts = [];

        foreach ($lines as $line) {
            $remaining[$line->index] = $line->total();
            $lineDiscounts[$line->index] = 0.0;
        }

        /** @var list<array{source: string, id: int|null, name: string, type: string, value: float, amount: float}> $applied */
        $applied = [];
        /** @var list<array{source: string, id: int|null, name: string, reason: string}> $rejected */
        $rejected = [];

        $total = 0.0;
        $couponId = null;
        $manualDiscount = 0.0;
        $hasRuleDiscount = false;

        // Legacy global discount kept for backwards compatibility with Phase 2.
        $globalPercent = max(0.0, min(100.0, $this->settings->float(
            'discount.percent',
            (float) config('support.pricing.discount_percent'),
        )));
        $globalFixed = max(0.0, $this->settings->float(
            'discount.fixed',
            (float) config('support.pricing.discount_fixed'),
        ));

        if (($globalPercent > 0.0 || $globalFixed > 0.0) && $lines !== []) {
            $amount = round($subtotal * $globalPercent / 100 + $globalFixed, 2);
            $amount = round(min($amount, $capacity), 2);
            $allocated = $this->allocate($amount, $lines, $remaining, $lineDiscounts);

            if ($allocated > 0.0) {
                $total = round($total + $allocated, 2);
                $applied[] = [
                    'source' => 'global',
                    'id' => null,
                    'name' => 'Descuento global',
                    'type' => 'percent',
                    'value' => $globalPercent,
                    'amount' => $allocated,
                ];
            }
        }

        $promotions = Promotion::query()
            ->availableAt($context->calculatedAt)
            ->with(['services:id', 'modalities:id'])
            ->orderBy('id')
            ->get();

        foreach ($promotions as $promotion) {
            if (! $this->supportsModality($promotion, $context->modalityId)) {
                continue;
            }

            $eligible = $this->eligibleLines($context, $promotion);

            if ($eligible === []) {
                continue;
            }

            $base = $this->baseFor($eligible);
            $quantity = array_sum(array_map(
                static fn (DiscountLine $line): float => $line->quantity,
                $eligible,
            ));

            if ($promotion->min_quantity > 1 && $quantity < $promotion->min_quantity) {
                continue;
            }

            if ($promotion->min_amount !== null && $base < (float) $promotion->min_amount) {
                continue;
            }

            if (! $promotion->is_cumulative && $hasRuleDiscount) {
                $rejected[] = [
                    'source' => 'promotion',
                    'id' => $promotion->id,
                    'name' => $promotion->name,
                    'reason' => 'La promoción no es acumulable con otros descuentos.',
                ];

                continue;
            }

            $amount = $this->ruleAmount(
                $promotion->discount_type,
                (float) $promotion->discount_value,
                $base,
                $promotion->max_discount_amount !== null ? (float) $promotion->max_discount_amount : null,
            );
            $amount = round(min($amount, $capacity - $total), 2);

            if ($amount <= 0.0) {
                continue;
            }

            $allocated = $this->allocate($amount, $eligible, $remaining, $lineDiscounts);

            if ($allocated <= 0.0) {
                continue;
            }

            $total = round($total + $allocated, 2);
            $hasRuleDiscount = true;
            $applied[] = [
                'source' => 'promotion',
                'id' => $promotion->id,
                'name' => $promotion->name,
                'type' => $promotion->discount_type->value,
                'value' => (float) $promotion->discount_value,
                'amount' => $allocated,
            ];
        }

        if ($context->couponCode !== null && trim($context->couponCode) !== '') {
            [$coupon, $couponRejection] = $this->resolveCoupon($context, $subtotal, $hasRuleDiscount);

            if ($coupon === null) {
                if ($couponRejection !== null) {
                    $rejected[] = $couponRejection;
                }
            } else {
                $eligible = $this->couponLines($context, $coupon);
                $base = $this->baseFor($eligible);
                $amount = $this->ruleAmount(
                    $coupon->discount_type,
                    (float) $coupon->discount_value,
                    $base,
                    $coupon->max_discount_amount !== null ? (float) $coupon->max_discount_amount : null,
                );
                $amount = round(min($amount, $capacity - $total), 2);
                $allocated = $this->allocate($amount, $eligible, $remaining, $lineDiscounts);

                if ($allocated > 0.0) {
                    $couponId = $coupon->id;
                    $total = round($total + $allocated, 2);
                    $hasRuleDiscount = true;
                    $applied[] = [
                        'source' => 'coupon',
                        'id' => $coupon->id,
                        'name' => $coupon->code,
                        'type' => $coupon->discount_type->value,
                        'value' => (float) $coupon->discount_value,
                        'amount' => $allocated,
                    ];
                }
            }
        }

        if ($context->manualDiscountAmount !== null && $context->manualDiscountAmount > 0.0) {
            if ($context->manualDiscountAuthorizedBy === null) {
                $rejected[] = [
                    'source' => 'manual',
                    'id' => null,
                    'name' => 'Descuento manual',
                    'reason' => 'El descuento manual requiere autorización administrativa.',
                ];
            } else {
                $amount = round(min($context->manualDiscountAmount, $capacity - $total, $subtotal - $total), 2);

                if ($amount > 0.0) {
                    $allocated = $this->allocate($amount, $lines, $remaining, $lineDiscounts);

                    if ($allocated > 0.0) {
                        $manualDiscount = $allocated;
                        $total = round($total + $allocated, 2);
                        $applied[] = [
                            'source' => 'manual',
                            'id' => $context->manualDiscountAuthorizedBy,
                            'name' => 'Descuento manual',
                            'type' => 'fixed',
                            'value' => $allocated,
                            'amount' => $allocated,
                        ];
                    }
                }
            }
        }

        return new DiscountResult(
            total: round(min($total, $subtotal), 2),
            applied: $applied,
            rejected: $rejected,
            lineDiscounts: $lineDiscounts,
            couponId: $couponId,
            manualDiscountAmount: $manualDiscount,
            manualDiscountReason: $manualDiscount > 0.0 ? $context->manualDiscountReason : null,
            manualDiscountAuthorizedBy: $manualDiscount > 0.0 ? $context->manualDiscountAuthorizedBy : null,
        );
    }

    private function globalCapacity(float $subtotal): float
    {
        $maxPercent = max(0.0, min(100.0, $this->settings->float(
            'discount.max_percent',
            (float) config('support.pricing.discount_max_percent'),
        )));
        $maxAmount = max(0.0, $this->settings->float(
            'discount.max_amount',
            (float) config('support.pricing.discount_max_amount'),
        ));

        $capacity = $maxPercent < 100.0 ? round($subtotal * $maxPercent / 100, 2) : $subtotal;

        if ($maxAmount > 0.0) {
            $capacity = min($capacity, $maxAmount);
        }

        return round(max(0.0, min($capacity, $subtotal)), 2);
    }

    private function supportsModality(Promotion $promotion, ?int $modalityId): bool
    {
        /** @var Collection<int, int> $modalities */
        $modalities = $promotion->modalities->pluck('id');

        return $modalities->isEmpty() || ($modalityId !== null && $modalities->contains($modalityId));
    }

    /**
     * @return list<DiscountLine>
     */
    private function eligibleLines(DiscountContext $context, Promotion $promotion): array
    {
        $scope = $promotion->applies_to ?? DiscountScope::ALL;
        /** @var list<int> $serviceIds */
        $serviceIds = $promotion->services->pluck('id')->all();

        return array_values(array_filter(
            $context->lines,
            static function (DiscountLine $line) use ($scope, $promotion, $serviceIds, $context): bool {
                return match ($scope) {
                    DiscountScope::ALL => true,
                    DiscountScope::SERVICE => in_array($line->serviceId, $serviceIds, true),
                    DiscountScope::CATEGORY => $line->categoryId !== null
                        && $line->categoryId === $promotion->service_category_id,
                    DiscountScope::CUSTOMER => $promotion->customer_id !== null
                        && $promotion->customer_id === $context->customerId,
                };
            },
        ));
    }

    /**
     * @return array{0: Coupon|null, 1: array{source: string, id: int|null, name: string, reason: string}|null}
     */
    private function resolveCoupon(DiscountContext $context, float $subtotal, bool $hasRuleDiscount): array
    {
        $code = strtoupper(trim((string) $context->couponCode));
        $coupon = Coupon::query()
            ->with('services:id')
            ->where('code', $code)
            ->first();

        if (! $coupon instanceof Coupon) {
            return [null, [
                'source' => 'coupon',
                'id' => null,
                'name' => $code,
                'reason' => 'El cupón no existe.',
            ]];
        }

        if (! $coupon->isActiveAt($context->calculatedAt)) {
            return [null, [
                'source' => 'coupon',
                'id' => $coupon->id,
                'name' => $coupon->code,
                'reason' => 'El cupón no está vigente.',
            ]];
        }

        if ($coupon->max_uses !== null && $coupon->redemptions()->count() >= $coupon->max_uses) {
            return [null, [
                'source' => 'coupon',
                'id' => $coupon->id,
                'name' => $coupon->code,
                'reason' => 'El cupón alcanzó su máximo de usos.',
            ]];
        }

        if ($coupon->uses_per_customer !== null
            && $coupon->redemptions()->where('customer_id', $context->customerId)->count() >= $coupon->uses_per_customer) {
            return [null, [
                'source' => 'coupon',
                'id' => $coupon->id,
                'name' => $coupon->code,
                'reason' => 'El cliente alcanzó el máximo de usos de este cupón.',
            ]];
        }

        if (! $coupon->is_cumulative && $hasRuleDiscount) {
            return [null, [
                'source' => 'coupon',
                'id' => $coupon->id,
                'name' => $coupon->code,
                'reason' => 'El cupón no es acumulable con otros descuentos.',
            ]];
        }

        if ($coupon->min_amount !== null && $subtotal < (float) $coupon->min_amount) {
            return [null, [
                'source' => 'coupon',
                'id' => $coupon->id,
                'name' => $coupon->code,
                'reason' => 'El monto mínimo del cupón no se alcanzó.',
            ]];
        }

        return [$coupon, null];
    }

    /**
     * @return list<DiscountLine>
     */
    private function couponLines(DiscountContext $context, Coupon $coupon): array
    {
        /** @var list<int> $serviceIds */
        $serviceIds = $coupon->services->pluck('id')->all();

        if ($serviceIds === []) {
            return $context->lines;
        }

        return array_values(array_filter(
            $context->lines,
            static fn (DiscountLine $line): bool => in_array($line->serviceId, $serviceIds, true),
        ));
    }

    /**
     * @param  list<DiscountLine>  $lines
     */
    private function baseFor(array $lines): float
    {
        return round(array_sum(array_map(
            static fn (DiscountLine $line): float => $line->total(),
            $lines,
        )), 2);
    }

    private function ruleAmount(DiscountType $type, float $value, float $base, ?float $maxAmount): float
    {
        $amount = $type === DiscountType::PERCENT
            ? $base * $value / 100
            : $value;

        if ($maxAmount !== null && $maxAmount > 0.0) {
            $amount = min($amount, $maxAmount);
        }

        return round(max(0.0, min($amount, $base)), 2);
    }

    /**
     * @param  list<DiscountLine>  $lines
     * @param  array<int, float>  $remaining
     * @param  array<int, float>  $lineDiscounts
     */
    private function allocate(float $amount, array $lines, array &$remaining, array &$lineDiscounts): float
    {
        if ($amount <= 0.0 || $lines === []) {
            return 0.0;
        }

        $available = round(array_sum(array_map(
            static fn (DiscountLine $line): float => $remaining[$line->index],
            $lines,
        )), 2);

        if ($available <= 0.0) {
            return 0.0;
        }

        $amount = round(min($amount, $available), 2);
        $lastIndex = $lines[count($lines) - 1]->index;
        $allocated = 0.0;

        foreach ($lines as $line) {
            $share = $line->index === $lastIndex
                ? round($amount - $allocated, 2)
                : round($amount * ($remaining[$line->index] / $available), 2);

            $share = round(min(max($share, 0.0), $remaining[$line->index]), 2);
            $lineDiscounts[$line->index] = round($lineDiscounts[$line->index] + $share, 2);
            $remaining[$line->index] = round($remaining[$line->index] - $share, 2);
            $allocated = round($allocated + $share, 2);
        }

        return $allocated;
    }
}
