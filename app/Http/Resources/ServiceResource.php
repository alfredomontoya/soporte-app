<?php

namespace App\Http\Resources;

use App\Models\Modality;
use App\Models\Service;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ServiceResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Service $service */
        $service = $this->resource;
        $price = $service->currentPrice();

        return [
            'id' => $service->id,
            'category_id' => $service->service_category_id,
            'category' => $service->category?->name,
            'name' => $service->name,
            'slug' => $service->slug,
            'description' => $service->description,
            'problems_solved' => $service->problems_solved,
            'included_work' => $service->included_work,
            'excluded_work' => $service->excluded_work,
            'requirements' => $service->requirements,
            'estimated_duration_minutes' => $service->estimated_duration_minutes,
            'image_path' => $service->image_path,
            'is_active' => $service->is_active,
            'current_price' => $price?->price,
            'currency' => $price?->currency,
            'modalities' => $service->modalities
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
