<?php

namespace Database\Factories;

use App\ConversationStatus;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            'channel_id' => Channel::factory(),
            'status' => ConversationStatus::BOT->value,
            'priority' => 'normal',
            'last_message_at' => now(),
        ];
    }
}
