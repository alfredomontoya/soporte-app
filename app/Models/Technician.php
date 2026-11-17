<?php

namespace App\Models;

use Database\Factories\TechnicianFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Technician extends Model
{
    /** @use HasFactory<TechnicianFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'user_id',
        'is_active',
        'max_daily_visits',
        'notes',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return HasMany<TechnicianSpecialty, $this> */
    public function specialties(): HasMany
    {
        return $this->hasMany(TechnicianSpecialty::class);
    }

    /** @return HasMany<TechnicianAvailability, $this> */
    public function availability(): HasMany
    {
        return $this->hasMany(TechnicianAvailability::class);
    }

    /** @return HasMany<ServiceVisit, $this> */
    public function visits(): HasMany
    {
        return $this->hasMany(ServiceVisit::class);
    }
}
