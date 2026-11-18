<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

/** Warns the assigned agent that the customer replied while a human owns the chat. */
class CustomerMessageReceived extends Notification
{
    use Queueable;

    public function __construct(
        public Conversation $conversation,
        public Message $message,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        $customer = $this->conversation->customer()->value('name');
        $customer = is_string($customer) ? $customer : 'Un cliente';

        return [
            'title' => "Nuevo mensaje de {$customer}",
            'body' => Str::limit($this->message->body, 120),
            'conversation_id' => $this->conversation->id,
            'url' => route('inbox.index', ['conversation' => $this->conversation->id]),
            'level' => 'info',
        ];
    }
}
