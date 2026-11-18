<?php

namespace App\Http\Resources;

use App\Models\Modality;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ModalityResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Modality $modality */
        $modality = $this->resource;

        return [
            'id' => $modality->id,
            'code' => $modality->code,
            'name' => $modality->name,
            'description' => $modality->description,
            'is_active' => $modality->is_active,
        ];
    }
}
