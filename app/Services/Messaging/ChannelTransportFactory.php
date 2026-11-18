<?php

namespace App\Services\Messaging;

use App\ChannelType;
use App\Contracts\ChannelTransport;
use App\Exceptions\ChannelTransportException;

/** Builds the outbound transport configured for each external channel. */
class ChannelTransportFactory
{
    public function __construct(private SimulatorChannelTransport $simulator) {}

    public function forChannel(string $code): ChannelTransport
    {
        return match ($code) {
            ChannelType::WHATSAPP->value => $this->whatsApp(),
            ChannelType::MESSENGER->value => $this->messenger(),
            default => throw new ChannelTransportException("Unsupported outbound channel [{$code}]."),
        };
    }

    private function whatsApp(): ChannelTransport
    {
        if ((string) config('support.integrations.whatsapp.driver', 'simulator') !== 'cloud') {
            return $this->simulator;
        }

        return new WhatsAppTransport(
            (string) config('support.integrations.whatsapp.token', ''),
            (string) config('support.integrations.whatsapp.phone_number_id', ''),
            (string) config('support.integrations.whatsapp.graph_version', 'v21.0'),
        );
    }

    private function messenger(): ChannelTransport
    {
        if ((string) config('support.integrations.messenger.driver', 'simulator') !== 'graph') {
            return $this->simulator;
        }

        return new MessengerTransport(
            (string) config('support.integrations.messenger.token', ''),
            (string) config('support.integrations.messenger.page_id', ''),
            (string) config('support.integrations.messenger.graph_version', 'v21.0'),
        );
    }
}
