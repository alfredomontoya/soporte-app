<?php

namespace App\Http\Requests\Promotions;

use App\DiscountScope;
use App\DiscountType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePromotionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage promotions') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'code' => [
                'nullable',
                'string',
                'max:50',
                Rule::unique('promotions', 'code')->ignore($this->route('promotion')),
            ],
            'description' => ['nullable', 'string', 'max:2000'],
            'discount_type' => ['sometimes', 'required', Rule::enum(DiscountType::class)],
            'discount_value' => ['sometimes', 'required', 'numeric', 'min:0'],
            'applies_to' => ['sometimes', 'required', Rule::enum(DiscountScope::class)],
            'service_category_id' => ['nullable', 'integer', 'exists:service_categories,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'min_quantity' => ['integer', 'min:1'],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_discount_amount' => ['nullable', 'numeric', 'min:0'],
            'starts_at' => ['nullable', 'date'],
            'ends_at' => ['nullable', 'date', 'after_or_equal:starts_at'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'is_cumulative' => ['boolean'],
            'is_active' => ['boolean'],
            'service_ids' => ['nullable', 'array'],
            'service_ids.*' => ['integer', 'exists:services,id'],
            'modality_ids' => ['nullable', 'array'],
            'modality_ids.*' => ['integer', 'exists:modalities,id'],
        ];
    }
}
