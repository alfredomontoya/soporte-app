<?php

namespace App\Http\Resources;

use App\Models\Customer;
use App\Models\CustomerAddress;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CustomerResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Customer $customer */
        $customer = $this->resource;

        return [
            'id' => $customer->id,
            'user_id' => $customer->user_id,
            'name' => $customer->name,
            'email' => $customer->email,
            'phone' => $customer->phone,
            'document_type' => $customer->document_type,
            'document_number' => $customer->document_number,
            'notes' => $customer->notes,
            'user' => $customer->user === null ? null : [
                'id' => $customer->user->id,
                'name' => $customer->user->name,
                'email' => $customer->user->email,
                'is_active' => $customer->user->is_active,
            ],
            'addresses' => $customer->addresses
                ->map(static fn (CustomerAddress $address): array => [
                    'id' => $address->id,
                    'label' => $address->label,
                    'address_line1' => $address->address_line1,
                    'address_line2' => $address->address_line2,
                    'city' => $address->city,
                    'postal_code' => $address->postal_code,
                    'latitude' => $address->latitude,
                    'longitude' => $address->longitude,
                    'is_default' => $address->is_default,
                ])
                ->values()
                ->all(),
            'service_requests_count' => $customer->service_requests_count ?? null,
            'created_at' => $customer->created_at,
        ];
    }
}
