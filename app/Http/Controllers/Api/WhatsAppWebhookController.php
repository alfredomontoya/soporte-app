<?php

namespace App\Http\Controllers\Api;

use App\ChannelType;

/** Receives WhatsApp Business Cloud events. */
class WhatsAppWebhookController extends ChannelWebhookController
{
    protected function channel(): ChannelType
    {
        return ChannelType::WHATSAPP;
    }
}
