<?php

namespace App\Http\Requests\Quotations;

use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

class CalculateQuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();

        return $user !== null
            && ($user->can('request quotations') || $user->can('approve quotations'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'service_request_id' => ['required', 'integer', 'exists:service_requests,id'],
            'services' => ['required', 'array', 'min:1'],
            'services.*.service_id' => ['required', 'integer', 'exists:services,id'],
            'services.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'include_diagnostic' => ['boolean'],
            'manual_distance_km' => ['nullable', 'numeric', 'min:0', 'max:10000'],
            'additional_charge_codes' => ['nullable', 'array'],
            'additional_charge_codes.*' => ['string', 'max:100'],
        ];
    }

    /**
     * @return array<int, callable(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                if ($this->filled('manual_distance_km') && ! $this->user()?->can('configure integrations')) {
                    $validator->errors()->add('manual_distance_km', 'La distancia manual requiere autorización administrativa.');
                }

                $serviceIds = array_column((array) $this->input('services'), 'service_id');

                if (count($serviceIds) !== count(array_unique($serviceIds))) {
                    $validator->errors()->add('services', 'No repita servicios; ajuste la cantidad.');
                }
            },
        ];
    }
}
