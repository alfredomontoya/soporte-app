<?php

namespace App\Http\Resources;

use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/** Staff-facing conversation payload for the human support inbox. */
class ConversationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Conversation $conversation */
        $conversation = $this->resource;
        $lastMessage = $conversation->relationLoaded('lastMessage')
            ? $conversation->lastMessage
            : null;
        $waitingSince = $lastMessage instanceof Message
            && $lastMessage->sender_type === 'customer'
            && $lastMessage->sent_at !== null
            ? (int) Carbon::parse((string) $lastMessage->sent_at)->diffInMinutes(now())
            : null;

        return [
            'id' => $conversation->id,
            'status' => $conversation->status,
            'priority' => $conversation->priority,
            'assigned_to' => $conversation->assigned_to,
            'assignee' => $conversation->assignee === null ? null : [
                'id' => $conversation->assignee->id,
                'name' => $conversation->assignee->name,
            ],
            'customer' => [
                'id' => $conversation->customer?->id,
                'user_id' => $conversation->customer?->user_id,
                'name' => $conversation->customer?->name,
                'phone' => $conversation->customer?->phone,
                'email' => $conversation->customer?->email,
            ],
            'channel' => [
                'id' => $conversation->channel?->id,
                'code' => $conversation->channel?->code,
                'name' => $conversation->channel?->name,
            ],
            'last_message_at' => $conversation->last_message_at,
            'closed_at' => $conversation->closed_at,
            'created_at' => $conversation->created_at,
            'unread_count' => $conversation->unread_count ?? 0,
            'waiting_minutes' => $waitingSince,
            'last_message' => $lastMessage === null
                ? null
                : new ConversationMessageResource($lastMessage),
            'messages' => ConversationMessageResource::collection(
                $this->whenLoaded('messages'),
            ),
        ];
    }
}
