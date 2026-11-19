<?php

namespace App\Http\Requests\Backups;

use App\BackupFrequency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreBackupScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage backups') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frequency' => ['required', Rule::enum(BackupFrequency::class)],
            'time' => ['required', 'date_format:H:i'],
            'retention_days' => ['required', 'integer', 'between:1,3650'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
