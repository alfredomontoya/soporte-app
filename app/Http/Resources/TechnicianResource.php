<?php

namespace App\Http\Resources;

use App\Models\Technician;
use App\Models\TechnicianAvailability;
use App\Models\TechnicianSpecialty;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TechnicianResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Technician $technician */
        $technician = $this->resource;

        return [
            'id' => $technician->id,
            'user_id' => $technician->user_id,
            'name' => $technician->user?->name,
            'email' => $technician->user?->email,
            'phone' => $technician->user?->phone,
            'is_active' => $technician->is_active,
            'max_daily_visits' => $technician->max_daily_visits,
            'notes' => $technician->notes,
            'specialties' => $technician->specialties
                ->map(static fn (TechnicianSpecialty $specialty): array => [
                    'id' => $specialty->service_category_id,
                    'name' => $specialty->serviceCategory?->name,
                ])
                ->values()
                ->all(),
            'availability' => $technician->availability
                ->map(static fn (TechnicianAvailability $slot): array => [
                    'id' => $slot->id,
                    'day_of_week' => $slot->day_of_week,
                    'start_time' => substr((string) $slot->start_time, 0, 5),
                    'end_time' => substr((string) $slot->end_time, 0, 5),
                    'is_available' => $slot->is_available,
                ])
                ->values()
                ->all(),
            'created_at' => $technician->created_at,
        ];
    }
}
