<?php

namespace App\Http\Resources;

use App\Models\Modality;
use App\Models\Promotion;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PromotionResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Promotion $promotion */
        $promotion = $this->resource;

        return [
            'id' => $promotion->id,
            'name' => $promotion->name,
            'code' => $promotion->code,
            'description' => $promotion->description,
            'discount_type' => $promotion->discount_type->value,
            'discount_value' => $promotion->discount_value,
            'applies_to' => $promotion->applies_to?->value,
            'service_category_id' => $promotion->service_category_id,
            'category' => $promotion->category?->name,
            'customer_id' => $promotion->customer_id,
            'customer' => $promotion->customer?->name,
            'min_quantity' => $promotion->min_quantity,
            'min_amount' => $promotion->min_amount,
            'max_discount_amount' => $promotion->max_discount_amount,
            'starts_at' => $promotion->starts_at,
            'ends_at' => $promotion->ends_at,
            'max_uses' => $promotion->max_uses,
            'used_count' => $promotion->used_count,
            'is_cumulative' => $promotion->is_cumulative,
            'is_active' => $promotion->is_active,
            'services' => $promotion->services
                ->map(static fn (Service $service): array => [
                    'id' => $service->id,
                    'name' => $service->name,
                ])
                ->values()
                ->all(),
            'modalities' => $promotion->modalities
                ->map(static fn (Modality $modality): array => [
                    'id' => $modality->id,
                    'code' => $modality->code,
                    'name' => $modality->name,
                ])
                ->values()
                ->all(),
        ];
    }
}
