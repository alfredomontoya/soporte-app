<?php

namespace App\Http\Resources;

use App\Models\Combo;
use App\Models\ComboItem;
use App\Models\Modality;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ComboResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Combo $combo */
        $combo = $this->resource;

        return [
            'id' => $combo->id,
            'name' => $combo->name,
            'slug' => $combo->slug,
            'description' => $combo->description,
            'image_path' => $combo->image_path,
            'individual_price' => $combo->individual_price,
            'promotional_price' => $combo->promotional_price,
            'discount_amount' => $combo->discount_amount,
            'starts_at' => $combo->starts_at,
            'ends_at' => $combo->ends_at,
            'is_active' => $combo->is_active,
            'items' => $combo->items
                ->map(static fn (ComboItem $item): array => [
                    'service_id' => $item->service_id,
                    'service' => $item->service?->name,
                    'quantity' => $item->quantity,
                ])
                ->values()
                ->all(),
            'modalities' => $combo->modalities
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
