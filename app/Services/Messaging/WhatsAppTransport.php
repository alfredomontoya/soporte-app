<?php

namespace App\Services\Messaging;

use App\Contracts\ChannelTransport;
use App\Exceptions\ChannelTransportException;
use Illuminate\Support\Facades\Http;

/** Sends text messages through the WhatsApp Business Cloud Graph API. */
class WhatsAppTransport implements ChannelTransport
{
    public function __construct(
        private string $token,
        private string $phoneNumberId,
        private string $graphVersion = 'v21.0',
    ) {}

    public function send(string $recipient, string $body): void
    {
        if ($this->token === '' || $this->phoneNumberId === '') {
            throw new ChannelTransportException('WhatsApp credentials are not configured.');
        }

        $response = Http::withToken($this->token)
            ->acceptJson()
            ->post("https://graph.facebook.com/{$this->graphVersion}/{$this->phoneNumberId}/messages", [
                'messaging_product' => 'whatsapp',
                'recipient_type' => 'individual',
                'to' => $recipient,
                'type' => 'text',
                'text' => [
                    'preview_url' => false,
                    'body' => $body,
                ],
            ]);

        if ($response->failed()) {
            throw new ChannelTransportException(
                'WhatsApp rejected the message: '.$response->body(),
            );
        }
    }
}
