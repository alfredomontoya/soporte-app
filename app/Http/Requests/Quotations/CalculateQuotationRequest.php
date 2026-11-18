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
            'services' => ['required_without_all:combo_ids,include_diagnostic', 'array'],
            'services.*.service_id' => ['required_with:services', 'integer', 'exists:services,id'],
            'services.*.quantity' => ['required_with:services', 'integer', 'min:1', 'max:50'],
            'combo_ids' => ['nullable', 'array'],
            'combo_ids.*' => ['integer', 'distinct', 'exists:combos,id'],
            'include_diagnostic' => ['boolean'],
            'coupon_code' => ['nullable', 'string', 'max:50'],
            'manual_discount_amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'manual_discount_reason' => ['nullable', 'string', 'max:500'],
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

                $services = is_array($this->input('services')) ? $this->input('services') : [];
                $combos = is_array($this->input('combo_ids')) ? $this->input('combo_ids') : [];

                if ($services === [] && $combos === [] && ! $this->boolean('include_diagnostic')) {
                    $validator->errors()->add('services', 'Incluya al menos un servicio, un combo o el diagnóstico.');
                }

                $serviceIds = array_column($services, 'service_id');

                if (count($serviceIds) !== count(array_unique($serviceIds))) {
                    $validator->errors()->add('services', 'No repita servicios; ajuste la cantidad.');
                }

                if ($this->filled('manual_discount_amount') && (float) $this->input('manual_discount_amount') > 0) {
                    if (! $this->user()?->can('approve quotations')) {
                        $validator->errors()->add('manual_discount_amount', 'El descuento manual requiere autorización administrativa.');
                    }

                    if (! $this->filled('manual_discount_reason')) {
                        $validator->errors()->add('manual_discount_reason', 'Indique el motivo del descuento manual.');
                    }
                }
            },
        ];
    }
}
