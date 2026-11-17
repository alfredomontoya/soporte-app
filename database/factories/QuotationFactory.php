<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Quotation;
use App\Models\ServiceRequest;
use App\QuotationStatus;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Quotation>
 */
class QuotationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'code' => 'COT-'.fake()->unique()->numerify('######'),
            'service_request_id' => ServiceRequest::factory(),
            'customer_id' => Customer::factory(),
            'version' => 1,
            'status' => QuotationStatus::DRAFT->value,
            'currency' => 'BOB',
            'subtotal' => 100,
            'total' => 100,
            'valid_until' => now()->addDays(15),
        ];
    }
}
