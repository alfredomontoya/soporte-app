<?php

namespace App\Http\Requests\Promotions;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateComboRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage combos') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'slug' => [
                'nullable',
                'string',
                'max:150',
                Rule::unique('combos', 'slug')->ignore($this->route('combo')),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'image_path' => ['nullable', 'string', 'max:255'],
            'individual_price' => ['sometimes', 'required', 'numeric', 'min:0'],
            'promotional_price' => ['sometimes', 'required', 'numeric', 'min:0', 'lte:individual_price'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'is_active' => ['boolean'],
            'items' => ['sometimes', 'required', 'array', 'min:1'],
            'items.*.service_id' => ['required', 'integer', 'distinct', 'exists:services,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'modality_ids' => ['nullable', 'array'],
            'modality_ids.*' => ['integer', 'exists:modalities,id'],
        ];
    }
}
