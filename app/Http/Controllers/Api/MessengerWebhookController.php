<?php

namespace App\Http\Controllers\Api;

use App\ChannelType;

/** Receives Facebook Messenger page events. */
class MessengerWebhookController extends ChannelWebhookController
{
    protected function channel(): ChannelType
    {
        return ChannelType::MESSENGER;
    }
}
