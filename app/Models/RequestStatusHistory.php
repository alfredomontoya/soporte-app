<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RequestStatusHistory extends Model
{
    /** @use HasFactory<Factory> */
    use HasFactory;

    /** The migration created the singular table name. */
    protected $table = 'request_status_history';

    /** The history is append-only; the table only stores `created_at`. */
    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'service_request_id',
        'from_status',
        'to_status',
        'changed_by',
        'note',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<ServiceRequest, $this> */
    public function request(): BelongsTo
    {
        return $this->belongsTo(ServiceRequest::class, 'service_request_id');
    }

    /** @return BelongsTo<User, $this> */
    public function changer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'changed_by');
    }
}
