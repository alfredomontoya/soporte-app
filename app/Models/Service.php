<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Date;

class Service extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    use SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'service_category_id',
        'name',
        'slug',
        'description',
        'problems_solved',
        'included_work',
        'excluded_work',
        'requirements',
        'estimated_duration_minutes',
        'image_path',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ServiceCategory::class, 'service_category_id');
    }

    /** @return HasMany<ServiceTask, $this> */
    public function tasks(): HasMany
    {
        return $this->hasMany(ServiceTask::class);
    }

    /** @return BelongsToMany<Modality, $this> */
    public function modalities(): BelongsToMany
    {
        return $this->belongsToMany(Modality::class, 'service_modalities');
    }

    /** @return HasMany<ServicePrice, $this> */
    public function prices(): HasMany
    {
        return $this->hasMany(ServicePrice::class);
    }

    /** Price vigente hoy, resolved from the loaded prices relation. */
    public function currentPrice(): ?ServicePrice
    {
        $now = Date::now();

        return $this->prices
            ->where('is_active', true)
            ->where('currency', config('support.currency'))
            ->filter(static function (ServicePrice $price) use ($now): bool {
                return ($price->valid_from === null || $price->valid_from <= $now)
                    && ($price->valid_to === null || $price->valid_to >= $now);
            })
            ->sortByDesc('valid_from')
            ->sortByDesc('id')
            ->first();
    }
}
