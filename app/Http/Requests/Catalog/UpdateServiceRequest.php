<?php

namespace App\Http\Requests\Catalog;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateServiceRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage services') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service_category_id' => ['sometimes', 'required', 'integer', 'exists:service_categories,id'],
            'name' => ['sometimes', 'required', 'string', 'max:100'],
            'slug' => [
                'nullable',
                'string',
                'max:100',
                Rule::unique('services', 'slug')->ignore($this->route('service')),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'problems_solved' => ['nullable', 'string', 'max:2000'],
            'included_work' => ['nullable', 'string', 'max:2000'],
            'excluded_work' => ['nullable', 'string', 'max:2000'],
            'requirements' => ['nullable', 'string', 'max:2000'],
            'estimated_duration_minutes' => ['nullable', 'integer', 'min:0'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'modality_ids' => ['sometimes', 'required', 'array', 'min:1'],
            'modality_ids.*' => ['integer', 'exists:modalities,id'],
        ];
    }
}
