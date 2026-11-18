<?php

namespace App\Notifications;

use App\Models\Conversation;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Alerts support staff that a customer asked for a human agent. */
class HumanSupportRequested extends Notification
{
    use Queueable;

    public function __construct(public Conversation $conversation) {}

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
            'title' => 'Solicitud de atención humana',
            'body' => "{$customer} solicita hablar con un asesor.",
            'conversation_id' => $this->conversation->id,
            'url' => route('inbox.index', ['conversation' => $this->conversation->id]),
            'level' => 'warning',
        ];
    }
}
