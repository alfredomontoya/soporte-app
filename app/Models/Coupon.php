<?php

namespace App\Models;

use App\DiscountType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $code
 * @property string|null $description
 * @property DiscountType $discount_type
 * @property string $discount_value
 * @property string|null $max_discount_amount
 * @property string|null $min_amount
 * @property int|null $max_uses
 * @property int|null $uses_per_customer
 * @property bool $is_cumulative
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property bool $is_active
 */
class Coupon extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'code',
        'description',
        'discount_type',
        'discount_value',
        'max_discount_amount',
        'min_amount',
        'max_uses',
        'uses_per_customer',
        'is_cumulative',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_uses' => 'integer',
            'uses_per_customer' => 'integer',
            'is_cumulative' => 'boolean',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return HasMany<CouponRedemption, $this> */
    public function redemptions(): HasMany
    {
        return $this->hasMany(CouponRedemption::class);
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'coupon_services');
    }

    public function isActiveAt(CarbonInterface $moment): bool
    {
        if (! $this->is_active) {
            return false;
        }

        if ($this->starts_at !== null && $this->starts_at->greaterThan($moment)) {
            return false;
        }

        if ($this->ends_at !== null && $this->ends_at->lessThan($moment)) {
            return false;
        }

        return true;
    }
}
