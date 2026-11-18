<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $name
 * @property string $slug
 * @property string|null $description
 * @property string|null $image_path
 * @property string $individual_price
 * @property string $promotional_price
 * @property string $discount_amount
 * @property CarbonInterface|null $starts_at
 * @property CarbonInterface|null $ends_at
 * @property bool $is_active
 */
class Combo extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'slug',
        'description',
        'image_path',
        'individual_price',
        'promotional_price',
        'discount_amount',
        'starts_at',
        'ends_at',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'individual_price' => 'decimal:2',
            'promotional_price' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return HasMany<ComboItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(ComboItem::class);
    }

    /** @return BelongsToMany<Service, $this> */
    public function services(): BelongsToMany
    {
        return $this->belongsToMany(Service::class, 'combo_items')->withPivot('quantity');
    }

    /** @return BelongsToMany<Modality, $this> */
    public function modalities(): BelongsToMany
    {
        return $this->belongsToMany(Modality::class, 'combo_modalities');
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

    /** @param  Builder<Combo>  $query */
    public function scopeAvailableAt(Builder $query, CarbonInterface $moment): void
    {
        $query->where('is_active', true)
            ->where(function (Builder $query) use ($moment): void {
                $query->whereNull('starts_at')->orWhere('starts_at', '<=', $moment);
            })
            ->where(function (Builder $query) use ($moment): void {
                $query->whereNull('ends_at')->orWhere('ends_at', '>=', $moment);
            });
    }
}
