<?php

namespace App\Http\Resources;

use App\Models\RequestItem;
use App\Models\RequestStatusHistory;
use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var ServiceRequest $serviceRequest */
        $serviceRequest = $this->resource;
        $quotation = $serviceRequest->latestQuotation;

        return [
            'id' => $serviceRequest->id,
            'code' => $serviceRequest->code,
            'status' => $serviceRequest->status,
            'distance_km' => $serviceRequest->distance_km,
            'notes' => $serviceRequest->notes,
            'requested_at' => $serviceRequest->requested_at,
            'created_at' => $serviceRequest->created_at,
            'customer' => [
                'id' => $serviceRequest->customer?->id,
                'user_id' => $serviceRequest->customer?->user_id,
                'name' => $serviceRequest->customer?->name,
                'email' => $serviceRequest->customer?->email,
                'phone' => $serviceRequest->customer?->phone,
            ],
            'branch' => $serviceRequest->branch === null ? null : [
                'id' => $serviceRequest->branch->id,
                'name' => $serviceRequest->branch->name,
            ],
            'channel' => [
                'id' => $serviceRequest->channel?->id,
                'code' => $serviceRequest->channel?->code,
                'name' => $serviceRequest->channel?->name,
            ],
            'modality' => [
                'id' => $serviceRequest->modality?->id,
                'code' => $serviceRequest->modality?->code,
                'name' => $serviceRequest->modality?->name,
            ],
            'address' => $serviceRequest->address === null ? null : [
                'id' => $serviceRequest->address->id,
                'label' => $serviceRequest->address->label,
                'address_line1' => $serviceRequest->address->address_line1,
                'address_line2' => $serviceRequest->address->address_line2,
                'city' => $serviceRequest->address->city,
                'latitude' => $serviceRequest->address->latitude,
                'longitude' => $serviceRequest->address->longitude,
            ],
            'items' => $serviceRequest->items
                ->map(static fn (RequestItem $item): array => [
                    'id' => $item->id,
                    'service_id' => $item->service_id,
                    'combo_id' => $item->combo_id,
                    'name' => $item->service_id !== null
                        ? $item->service->name
                        : $item->combo?->name,
                    'quantity' => $item->quantity,
                ])
                ->values()
                ->all(),
            'latest_quotation' => $quotation === null ? null : [
                'id' => $quotation->id,
                'code' => $quotation->code,
                'version' => $quotation->version,
                'status' => $quotation->status,
                'currency' => $quotation->currency,
                'total' => $quotation->total,
                'valid_until' => $quotation->valid_until,
            ],
            'visits' => $serviceRequest->visits
                ->sortBy('scheduled_at')
                ->map(static fn (ServiceVisit $visit): array => [
                    'id' => $visit->id,
                    'technician_id' => $visit->technician_id,
                    'technician' => $visit->technician?->user?->name,
                    'scheduled_at' => $visit->scheduled_at,
                    'finished_at' => $visit->finished_at,
                    'status' => $visit->status,
                    'address' => $visit->address,
                    'notes' => $visit->notes,
                ])
                ->values()
                ->all(),
            'status_history' => $serviceRequest->statusHistory
                ->sortByDesc('id')
                ->map(static fn (RequestStatusHistory $entry): array => [
                    'id' => $entry->id,
                    'from_status' => $entry->from_status,
                    'to_status' => $entry->to_status,
                    'note' => $entry->note,
                    'changed_by' => $entry->changer?->name,
                    'created_at' => $entry->created_at,
                ])
                ->values()
                ->all(),
        ];
    }
}
