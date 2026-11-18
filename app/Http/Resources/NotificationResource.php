<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Notifications\DatabaseNotification;

class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var DatabaseNotification $notification */
        $notification = $this->resource;
        $data = $notification->data;

        return [
            'id' => $notification->id,
            'type' => class_basename($notification->type),
            'title' => is_string($data['title'] ?? null) ? $data['title'] : 'Notificación',
            'body' => is_string($data['body'] ?? null) ? $data['body'] : '',
            'conversation_id' => is_numeric($data['conversation_id'] ?? null)
                ? (int) $data['conversation_id']
                : null,
            'url' => is_string($data['url'] ?? null) ? $data['url'] : null,
            'level' => is_string($data['level'] ?? null) ? $data['level'] : 'info',
            'read_at' => $notification->read_at,
            'created_at' => $notification->created_at,
        ];
    }
}
