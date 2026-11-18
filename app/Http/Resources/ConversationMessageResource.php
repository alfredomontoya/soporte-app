<?php

namespace App\Http\Resources;

use App\Models\Message;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ConversationMessageResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Message $message */
        $message = $this->resource;
        $metadata = $message->getAttribute('metadata');

        if (is_string($metadata)) {
            $metadata = json_decode($metadata, true);
        }

        $metadata = is_array($metadata) ? $metadata : [];

        return [
            'id' => $message->id,
            'sender_type' => $message->sender_type,
            'sender_id' => $message->sender_id,
            'sender_name' => $message->sender?->name,
            'body' => $message->body,
            'kind' => is_string($metadata['kind'] ?? null) ? $metadata['kind'] : 'text',
            'options' => is_array($metadata['options'] ?? null) ? $metadata['options'] : [],
            'is_read' => $message->is_read,
            'sent_at' => $message->sent_at,
        ];
    }
}
