<?php

namespace App\Notifications;

use App\Models\Conversation;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/** Notifies a technician that a conversation was assigned to them. */
class ConversationAssigned extends Notification
{
    use Queueable;

    public function __construct(
        public Conversation $conversation,
        public ?User $assignedBy = null,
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
        $by = $this->assignedBy?->name;

        return [
            'title' => 'Conversación asignada',
            'body' => $by === null
                ? "Se te asignó la conversación de {$customer}."
                : "{$by} te asignó la conversación de {$customer}.",
            'conversation_id' => $this->conversation->id,
            'url' => route('inbox.index', ['conversation' => $this->conversation->id]),
            'level' => 'info',
        ];
    }
}
