<?php

namespace App\Http\Resources;

use App\Models\Quotation;
use App\Models\QuotationItem;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuotationResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Quotation $quotation */
        $quotation = $this->resource;

        return [
            'id' => $quotation->id,
            'code' => $quotation->code,
            'service_request_id' => $quotation->service_request_id,
            'version' => $quotation->version,
            'status' => $quotation->status,
            'currency' => $quotation->currency,
            'subtotal' => $quotation->subtotal,
            'discount_total' => $quotation->discount_total,
            'manual_discount_amount' => $quotation->manual_discount_amount,
            'manual_discount_reason' => $quotation->manual_discount_reason,
            'manual_discount_authorized_by' => $quotation->manual_discount_authorized_by,
            'coupon_id' => $quotation->coupon_id,
            'coupon_code' => $quotation->coupon?->code,
            'transport_total' => $quotation->transport_total,
            'home_visit_total' => $quotation->home_visit_total,
            'tax_total' => $quotation->tax_total,
            'total' => $quotation->total,
            'valid_until' => $quotation->valid_until,
            'accepted_at' => $quotation->accepted_at,
            'notes' => $quotation->notes,
            'calculation_snapshot' => $quotation->calculation_snapshot,
            'items' => $quotation->items
                ->map(static fn (QuotationItem $item): array => [
                    'id' => $item->id,
                    'concept_type' => $item->concept_type,
                    'reference_id' => $item->reference_id,
                    'description' => $item->description,
                    'quantity' => $item->quantity,
                    'unit_price_snapshot' => $item->unit_price_snapshot,
                    'discount_amount' => $item->discount_amount,
                    'total' => $item->total,
                ])
                ->values()
                ->all(),
        ];
    }
}
