<?php

namespace App\Contracts;

/**
 * Outbound transport for an external messaging channel.
 *
 * The chatbot and the inbox only know the recipient identifier and the text;
 * every provider-specific payload is built by the concrete transport.
 */
interface ChannelTransport
{
    public function send(string $recipient, string $body): void;
}
