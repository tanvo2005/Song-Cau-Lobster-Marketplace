<?php

declare(strict_types=1);

namespace App\Http\Resources\Notification;

use App\Models\UserNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin UserNotification
 */
final class NotificationResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var UserNotification $n */
        $n = $this->resource;
        $payload = $n->data;

        return [
            'id' => $n->id,
            'type' => $n->type,
            'title' => (string) ($payload['title'] ?? ''),
            'body' => (string) ($payload['body'] ?? ''),
            'action_url' => isset($payload['action_url']) && is_string($payload['action_url']) ? $payload['action_url'] : null,
            'meta' => isset($payload['meta']) && is_array($payload['meta']) ? $payload['meta'] : [],
            'is_read' => $n->read_at !== null,
            'read_at' => $n->read_at?->toISOString(),
            'created_at' => $n->created_at?->toISOString(),
        ];
    }
}
