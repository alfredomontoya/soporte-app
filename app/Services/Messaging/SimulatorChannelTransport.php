<?php

namespace App\Services\Messaging;

use App\Contracts\ChannelTransport;
use Illuminate\Support\Facades\Log;

/**
 * Records outbound messages instead of calling a provider.
 *
 * It is a singleton so tests can assert what the application tried to send
 * while the real credentials are not configured.
 */
class SimulatorChannelTransport implements ChannelTransport
{
    /** @var list<array{recipient: string, body: string}> */
    private array $sent = [];

    public function send(string $recipient, string $body): void
    {
        $this->sent[] = ['recipient' => $recipient, 'body' => $body];

        Log::info('Outbound channel message (simulator)', [
            'recipient' => $recipient,
            'body' => $body,
        ]);
    }

    /** @return list<array{recipient: string, body: string}> */
    public function sent(): array
    {
        return $this->sent;
    }

    public function flush(): void
    {
        $this->sent = [];
    }
}
