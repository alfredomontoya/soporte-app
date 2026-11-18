<?php

namespace App\Models;

use Database\Factories\QuickResponseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/** Reusable reply templates used by support agents in the inbox. */
class QuickResponse extends Model
{
    /** @use HasFactory<QuickResponseFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'title',
        'body',
        'sort_order',
        'is_active',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
            'is_active' => 'boolean',
            'created_at' => 'datetime',
            'updated_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<QuickResponse>  $query
     * @return Builder<QuickResponse>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
