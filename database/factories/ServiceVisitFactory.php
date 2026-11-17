<?php

namespace Database\Factories;

use App\Models\ServiceRequest;
use App\Models\ServiceVisit;
use App\Models\Technician;
use App\VisitStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceVisit>
 */
class ServiceVisitFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'service_request_id' => ServiceRequest::factory(),
            'technician_id' => Technician::factory(),
            'status' => VisitStatus::SCHEDULED->value,
            'scheduled_at' => now()->addDay(),
        ];
    }
}
