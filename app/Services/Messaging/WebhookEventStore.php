<?php

namespace App\Services\Messaging;

use App\Models\WebhookEvent;

/**
 * Persists inbound provider events so retries from WhatsApp or Messenger do
 * not duplicate messages or chatbot replies.
 */
class WebhookEventStore
{
    /**
     * Returns the event that still needs processing, or null when it was
     * already completed. Failed events are retried and their attempts counted.
     *
     * @param  array<string, mixed>  $payload
     */
    public function begin(
        string $channel,
        string $externalId,
        string $eventType,
        array $payload,
        bool $signatureValid,
    ): ?WebhookEvent {
        $event = WebhookEvent::query()->firstOrCreate(
            ['channel' => $channel, 'external_id' => $externalId],
            [
                'event_type' => $eventType,
                'payload' => $payload,
                'signature_valid' => $signatureValid,
                'attempts' => 0,
            ],
        );

        if ($event->processed_at !== null) {
            return null;
        }

        $event->increment('attempts');

        return $event;
    }

    public function markProcessed(WebhookEvent $event): void
    {
        $event->update([
            'processed_at' => now(),
            'error' => null,
        ]);
    }

    public function markFailed(WebhookEvent $event, string $error): void
    {
        $event->update(['error' => $error]);
    }
}
