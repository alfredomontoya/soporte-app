<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BackupLog extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'backup_record_id',
        'backup_schedule_id',
        'action',
        'status',
        'message',
        'executed_by',
        'executed_at',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'executed_at' => 'datetime',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BackupRecord, $this> */
    public function record(): BelongsTo
    {
        return $this->belongsTo(BackupRecord::class);
    }

    /** @return BelongsTo<BackupSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(BackupSchedule::class);
    }

    /** @return BelongsTo<User, $this> */
    public function executor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'executed_by');
    }
}
