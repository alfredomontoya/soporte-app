<?php

namespace App\Services\Messaging;

use App\ChannelType;
use App\ConversationStatus;
use App\Models\Channel;
use App\Models\Conversation;
use App\Models\Customer;
use App\Services\Chatbot\ChatbotEngine;
use Throwable;

/**
 * Turns WhatsApp and Messenger webhook payloads into chatbot messages.
 *
 * Every provider event is recorded before processing, so a retry from the
 * platform is acknowledged without duplicating the message or the bot reply.
 */
class InboundMessageProcessor
{
    public function __construct(
        private ChatbotEngine $engine,
        private WebhookEventStore $events,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return int Number of provider messages processed in this call.
     */
    public function process(ChannelType $type, array $payload, bool $signatureValid): int
    {
        $inbound = match ($type) {
            ChannelType::WHATSAPP => $this->whatsAppMessages($payload),
            ChannelType::MESSENGER => $this->messengerMessages($payload),
            ChannelType::WEB => [],
        };

        $processed = 0;

        foreach ($inbound as $message) {
            $event = $this->events->begin(
                $type->value,
                $message['external_id'],
                'message',
                $payload,
                $signatureValid,
            );

            if ($event === null) {
                continue;
            }

            try {
                $this->dispatch($type, $message);
                $this->events->markProcessed($event);
                $processed++;
            } catch (Throwable $exception) {
                $this->events->markFailed($event, $exception->getMessage());
                report($exception);
            }
        }

        return $processed;
    }

    /**
     * @param  array{external_id: string, contact_id: string, name: ?string, text: string}  $message
     */
    private function dispatch(ChannelType $type, array $message): void
    {
        $channel = Channel::query()->firstOrCreate(
            ['code' => $type->value],
            [
                'name' => $type === ChannelType::WHATSAPP ? 'WhatsApp' : 'Messenger',
                'is_active' => true,
            ],
        );

        $conversation = Conversation::query()
            ->where('channel_id', $channel->id)
            ->where('external_contact_id', $message['contact_id'])
            ->latest('id')
            ->first();

        $customer = $conversation?->customer;

        if (! $customer instanceof Customer) {
            $customer = Customer::query()->create([
                'name' => $message['name'] ?? ($type === ChannelType::WHATSAPP
                    ? 'Cliente WhatsApp'
                    : 'Cliente Messenger'),
                'phone' => $type === ChannelType::WHATSAPP ? $message['contact_id'] : null,
                'email' => null,
            ]);
        }

        if (! $conversation instanceof Conversation
            || $conversation->status === ConversationStatus::CLOSED->value) {
            $conversation = $this->engine->startOnChannel(
                $channel,
                $customer,
                $message['contact_id'],
            );
        }

        $this->engine->handle(
            $conversation,
            $this->resolveOption($conversation, $message['text']),
            null,
            null,
            $message['external_id'],
        );
    }

    /**
     * External channels receive a numbered text menu instead of buttons, so a
     * numeric reply is translated back to the quick-reply value.
     */
    private function resolveOption(Conversation $conversation, string $text): string
    {
        $trimmed = trim($text);

        if (! ctype_digit($trimmed)) {
            return $text;
        }

        $lastBotMessage = $conversation->messages()
            ->where('sender_type', 'bot')
            ->latest('id')
            ->first();

        $metadata = $lastBotMessage?->metadata;

        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true);
        }

        $options = is_array($metadata) && is_array($metadata['options'] ?? null)
            ? $metadata['options']
            : [];
        $index = (int) $trimmed;

        if ($index < 1 || $index > count($options)) {
            return $text;
        }

        $option = $options[$index - 1];
        $value = is_array($option) ? ($option['value'] ?? null) : null;

        return is_string($value) && $value !== '' ? $value : $text;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{external_id: string, contact_id: string, name: ?string, text: string}>
     */
    private function whatsAppMessages(array $payload): array
    {
        $messages = [];
        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $changes = is_array($entry['changes'] ?? null) ? $entry['changes'] : [];

            foreach ($changes as $change) {
                if (! is_array($change)) {
                    continue;
                }

                $value = is_array($change['value'] ?? null) ? $change['value'] : [];
                $contacts = is_array($value['contacts'] ?? null) ? $value['contacts'] : [];
                $name = $this->whatsAppContactName($contacts);
                $inbound = is_array($value['messages'] ?? null) ? $value['messages'] : [];

                foreach ($inbound as $message) {
                    if (! is_array($message)) {
                        continue;
                    }

                    $externalId = $message['id'] ?? null;
                    $contactId = $message['from'] ?? null;
                    $text = $this->whatsAppText($message);

                    if (! is_string($externalId) || ! is_string($contactId)
                        || $externalId === '' || $contactId === ''
                        || $text === null || $text === '') {
                        continue;
                    }

                    $messages[] = [
                        'external_id' => $externalId,
                        'contact_id' => $contactId,
                        'name' => $name,
                        'text' => $text,
                    ];
                }
            }
        }

        return $messages;
    }

    /**
     * @param  array<int, mixed>  $contacts
     */
    private function whatsAppContactName(array $contacts): ?string
    {
        $contact = $contacts[0] ?? null;

        if (! is_array($contact)) {
            return null;
        }

        $profile = is_array($contact['profile'] ?? null) ? $contact['profile'] : [];
        $name = $profile['name'] ?? null;

        return is_string($name) && trim($name) !== '' ? trim($name) : null;
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function whatsAppText(array $message): ?string
    {
        $type = $message['type'] ?? null;

        if ($type === 'text') {
            $text = is_array($message['text'] ?? null) ? $message['text'] : [];
            $body = $text['body'] ?? null;

            return is_string($body) ? trim($body) : null;
        }

        if ($type === 'button') {
            $button = is_array($message['button'] ?? null) ? $message['button'] : [];
            $body = $button['text'] ?? null;

            return is_string($body) ? trim($body) : null;
        }

        if ($type === 'interactive') {
            $interactive = is_array($message['interactive'] ?? null) ? $message['interactive'] : [];

            foreach (['button_reply', 'list_reply'] as $key) {
                $reply = is_array($interactive[$key] ?? null) ? $interactive[$key] : [];
                $title = $reply['title'] ?? null;

                if (is_string($title) && trim($title) !== '') {
                    return trim($title);
                }
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return list<array{external_id: string, contact_id: string, name: ?string, text: string}>
     */
    private function messengerMessages(array $payload): array
    {
        $messages = [];
        $entries = is_array($payload['entry'] ?? null) ? $payload['entry'] : [];

        foreach ($entries as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $events = is_array($entry['messaging'] ?? null) ? $entry['messaging'] : [];

            foreach ($events as $event) {
                if (! is_array($event)) {
                    continue;
                }

                $message = $event['message'] ?? null;

                if (! is_array($message) || ($message['is_echo'] ?? false) === true) {
                    continue;
                }

                $externalId = $message['mid'] ?? null;
                $sender = is_array($event['sender'] ?? null) ? $event['sender'] : [];
                $contactId = $sender['id'] ?? null;
                $text = $message['text'] ?? null;

                if (! is_string($externalId) || ! is_string($contactId)
                    || $externalId === '' || $contactId === ''
                    || ! is_string($text) || trim($text) === '') {
                    continue;
                }

                $messages[] = [
                    'external_id' => $externalId,
                    'contact_id' => $contactId,
                    'name' => null,
                    'text' => trim($text),
                ];
            }
        }

        return $messages;
    }
}
