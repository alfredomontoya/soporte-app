<?php

namespace Database\Factories;

use App\Models\Channel;
use App\Models\Customer;
use App\Models\Modality;
use App\Models\ServiceRequest;
use App\RequestStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceRequest>
 */
class ServiceRequestFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => 'SR-'.fake()->unique()->numerify('######'),
            'customer_id' => Customer::factory(),
            'channel_id' => Channel::factory(),
            'modality_id' => Modality::factory(),
            'status' => RequestStatus::PENDING_REVIEW->value,
            'requested_at' => now(),
        ];
    }
}
