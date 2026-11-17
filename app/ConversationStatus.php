<?php

namespace App;

/**
 * Conversation lifecycle.
 * While a human is assigned the chatbot must not answer automatically.
 */
enum ConversationStatus: string
{
    case BOT = 'bot';
    case HUMAN_REQUESTED = 'human_requested';
    case ASSIGNED = 'assigned';
    case IN_PROGRESS = 'in_progress';
    case CLOSED = 'closed';
}
