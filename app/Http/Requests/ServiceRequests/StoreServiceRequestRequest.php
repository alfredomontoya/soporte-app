<?php

namespace App\Http\Requests\ServiceRequests;

use App\Models\ServiceRequest;
use Illuminate\Foundation\Http\FormRequest;

class StoreServiceRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', ServiceRequest::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'channel_id' => ['required', 'integer', 'exists:channels,id'],
            'modality_id' => ['required', 'integer', 'exists:modalities,id'],
            'branch_id' => ['nullable', 'integer', 'exists:branches,id'],
            'customer_address_id' => ['nullable', 'integer', 'exists:customer_addresses,id'],
            'distance_km' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.service_id' => ['required', 'integer', 'exists:services,id'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:50'],
        ];
    }
}
