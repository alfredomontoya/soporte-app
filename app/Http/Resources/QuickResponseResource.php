<?php

namespace App\Http\Resources;

use App\Models\QuickResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuickResponseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var QuickResponse $quickResponse */
        $quickResponse = $this->resource;

        return [
            'id' => $quickResponse->id,
            'title' => $quickResponse->title,
            'body' => $quickResponse->body,
            'sort_order' => $quickResponse->sort_order,
            'is_active' => $quickResponse->is_active,
            'created_at' => $quickResponse->created_at,
        ];
    }
}
