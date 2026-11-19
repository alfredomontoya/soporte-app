<?php

namespace App\Models;

use Database\Factories\BackupRecordFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BackupRecord extends Model
{
    /** @use HasFactory<BackupRecordFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'filename',
        'disk',
        'path',
        'size_bytes',
        'checksum',
        'status',
        'created_by',
        'backup_schedule_id',
        'finished_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'finished_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<BackupSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BackupSchedule::class, 'backup_schedule_id');
    }

    /** @return HasMany<BackupLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(BackupLog::class, 'backup_record_id');
    }
}
