<?php

namespace App\Http\Requests\Catalog;

use App\Services\Pricing\PricingSettings;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdatePricingSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage prices') ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'settings' => ['required', 'array', 'min:1'],
            'settings.*.key' => ['required', Rule::in(PricingSettings::SETTABLE_KEYS)],
            'settings.*.value' => ['required', 'numeric', 'min:0'],
        ];
    }
}
