<?php

namespace App\Http\Requests\Backups;

use App\BackupFrequency;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateBackupScheduleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage backups') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'frequency' => ['sometimes', 'required', Rule::enum(BackupFrequency::class)],
            'time' => ['sometimes', 'required', 'date_format:H:i'],
            'retention_days' => ['sometimes', 'required', 'integer', 'between:1,3650'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
