<?php

namespace App\Http\Resources;

use App\Models\Branch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class BranchResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Branch $branch */
        $branch = $this->resource;

        return [
            'id' => $branch->id,
            'code' => $branch->code,
            'name' => $branch->name,
            'address' => $branch->address,
            'city' => $branch->city,
            'phone' => $branch->phone,
            'latitude' => $branch->latitude,
            'longitude' => $branch->longitude,
            'opening_hours' => $branch->opening_hours,
            'is_active' => $branch->is_active,
            'created_at' => $branch->created_at,
        ];
    }
}
