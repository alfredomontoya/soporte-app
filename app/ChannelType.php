<?php

namespace App;

/** Channels sharing the same conversation engine. */
enum ChannelType: string
{
    case WEB = 'web';
    case WHATSAPP = 'whatsapp';
    case MESSENGER = 'messenger';
}
