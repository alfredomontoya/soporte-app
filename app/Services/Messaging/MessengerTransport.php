<?php

namespace App\Services\Messaging;

use App\Contracts\ChannelTransport;
use App\Exceptions\ChannelTransportException;
use Illuminate\Support\Facades\Http;

/** Sends text messages through the Facebook Messenger Send API. */
class MessengerTransport implements ChannelTransport
{
    public function __construct(
        private string $token,
        private string $pageId,
        private string $graphVersion = 'v21.0',
    ) {}

    public function send(string $recipient, string $body): void
    {
        if ($this->token === '' || $this->pageId === '') {
            throw new ChannelTransportException('Messenger credentials are not configured.');
        }

        $response = Http::asForm()
            ->acceptJson()
            ->post("https://graph.facebook.com/{$this->graphVersion}/{$this->pageId}/messages", [
                'access_token' => $this->token,
                'recipient' => json_encode(['id' => $recipient]),
                'messaging_type' => 'RESPONSE',
                'message' => json_encode(['text' => $body]),
            ]);

        if ($response->failed()) {
            throw new ChannelTransportException(
                'Messenger rejected the message: '.$response->body(),
            );
        }
    }
}
