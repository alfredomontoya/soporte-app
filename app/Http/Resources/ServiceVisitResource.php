<?php

namespace App\Http\Resources;

use App\Models\ServiceVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceVisitResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ServiceVisit $visit */
        $visit = $this->resource;

        return [
            'id' => $visit->id,
            'service_request_id' => $visit->service_request_id,
            'request' => [
                'id' => $visit->request?->id,
                'code' => $visit->request?->code,
                'status' => $visit->request?->status,
                'customer' => $visit->request?->customer?->name,
                'address' => $visit->request?->address?->address_line1,
            ],
            'technician_id' => $visit->technician_id,
            'technician' => $visit->technician === null ? null : [
                'id' => $visit->technician->id,
                'name' => $visit->technician->user?->name,
                'phone' => $visit->technician->user?->phone,
            ],
            'scheduled_at' => $visit->scheduled_at,
            'finished_at' => $visit->finished_at,
            'status' => $visit->status,
            'address' => $visit->address,
            'notes' => $visit->notes,
            'created_at' => $visit->created_at,
        ];
    }
}
