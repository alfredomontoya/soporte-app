<?php

namespace App\Services\Messaging;

use App\ChannelType;
use App\Models\Channel;
use App\Models\Conversation;
use Throwable;

/**
 * Delivers a message to the conversation's external channel.
 *
 * Web conversations are intentionally skipped: their replies live in the
 * public chat UI and have no provider to call.
 */
class OutboundMessenger
{
    public function __construct(private ChannelTransportFactory $factory) {}

    public function send(Conversation $conversation, string $body): bool
    {
        $channel = $conversation->relationLoaded('channel')
            ? $conversation->channel
            : Channel::query()->find($conversation->channel_id);

        $code = $channel instanceof Channel ? $channel->code : null;
        $recipient = $conversation->external_contact_id;

        if ($code === null
            || $code === ChannelType::WEB->value
            || $recipient === null
            || $recipient === '') {
            return false;
        }

        try {
            $this->factory->forChannel($code)->send($recipient, $body);

            return true;
        } catch (Throwable $exception) {
            // A provider outage must not erase the message already stored locally.
            report($exception);

            return false;
        }
    }
}
