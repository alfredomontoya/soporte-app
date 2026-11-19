<?php

namespace App\Models;

use Database\Factories\BackupScheduleFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupSchedule extends Model
{
    /** @use HasFactory<BackupScheduleFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'frequency',
        'time',
        'retention_days',
        'is_active',
        'last_run_at',
        'next_run_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'last_run_at' => 'datetime',
            'next_run_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return HasMany<BackupLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(BackupLog::class, 'backup_schedule_id');
    }
}
