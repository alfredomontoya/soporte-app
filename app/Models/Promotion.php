<?php

namespace App\Models;

use App\DiscountScope;
use App\DiscountType;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property int $id
 * @property string $name
 * @property string|null $code
 * @property string|null $description
 * @property DiscountType $discount_type
 * @property string $discount_value
 * @property DiscountScope|null $applies_to
 * @property int|null $service_category_id
 * @property int|null $customer_id
 * @property int $min_quantity
 * @property string|null $min_amount
 * @property string|null $max_discount_amount
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property int|null $max_uses
 * @property int $used_count
 * @property bool $is_cumulative
 * @property bool $is_active
 */
class Promotion extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'code',
        'description',
        'discount_type',
        'discount_value',
        'applies_to',
        'service_category_id',
        'customer_id',
        'min_quantity',
        'min_amount',
        'max_discount_amount',
        'starts_at',
        'ends_at',
        'max_uses',
        'used_count',
        'is_cumulative',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'discount_type' => DiscountType::class,
            'applies_to' => DiscountScope::class,
            'discount_value' => 'decimal:2',
            'min_amount' => 'decimal:2',
            'max_discount_amount' => 'decimal:2',
            'min_quantity' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'is_cumulative' => 'boolean',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'promotion_services');
    }

    /** @return BelongsToMany<Modality, $this> */
    public function modalities(): BelongsToMany
    {
        return $this->belongsToMany(Modality::class, 'promotion_modalities');
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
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

        return $this->max_uses === null || $this->used_count < $this->max_uses;
    }

    /** @param  Builder<Promotion>  $query */
    public function scopeAvailableAt(Builder $query, CarbonInterface $moment): void
    {
        $query->where('is_active', true)
            ->where(function (Builder $query) use ($moment): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $moment);
            })
            ->where(function (Builder $query) use ($moment): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $moment);
            })
            ->where(function (Builder $query): void {
                $query->whereNull('max_uses')->orWhereColumn('used_count', '<', 'max_uses');
            });
    }
}
