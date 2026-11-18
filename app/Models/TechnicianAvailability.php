<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class TechnicianAvailability extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /** @var string */
    protected $table = 'technician_availability';

    /** @var list<string> */
    protected $fillable = [
        'technician_id',
        'day_of_week',
        'start_time',
        'end_time',
        'is_available',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_available' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Technician, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(Technician::class);
    }
}
