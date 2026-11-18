<?php

namespace App\Http\Resources;

use App\ConversationStatus;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ServiceRequest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public chat payload. The opaque token is the only credential a guest needs
 * to resume the conversation, so it is never listed anywhere else.
 */
class ChatConversationResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray($request): array
    {
        /** @var Conversation $conversation */
        $conversation = $this->resource;
        $state = $conversation->getAttribute('bot_state');

        if (is_string($state)) {
            $state = json_decode($state, true);
        }

        $state = is_array($state) ? $state : [];
        $requestId = is_numeric($state['request_id'] ?? null) ? (int) $state['request_id'] : null;

        return [
            'token' => $conversation->public_token,
            'status' => $conversation->status,
            'is_bot_active' => $conversation->status === ConversationStatus::BOT->value,
            'step' => is_string($state['step'] ?? null) ? $state['step'] : null,
            'request_code' => $requestId !== null
                ? ServiceRequest::query()->whereKey($requestId)->value('code')
                : null,
            'messages' => $conversation->messages
                ->sortBy('id')
                ->values()
                ->map(static function (Message $message): array {
                    $metadata = $message->getAttribute('metadata');

                    if (is_string($metadata)) {
                        $metadata = json_decode($metadata, true);
                    }

                    $metadata = is_array($metadata) ? $metadata : [];
                    $options = is_array($metadata['options'] ?? null) ? $metadata['options'] : [];

                    return [
                        'id' => $message->id,
                        'sender' => $message->sender_type,
                        'body' => $message->body,
                        'kind' => is_string($metadata['kind'] ?? null) ? $metadata['kind'] : 'text',
                        'options' => $options,
                        'sent_at' => $message->sent_at,
                    ];
                })
                ->all(),
        ];
    }
}
