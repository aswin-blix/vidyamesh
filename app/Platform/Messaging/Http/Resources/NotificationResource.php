<?php

namespace App\Platform\Messaging\Http\Resources;

use App\Platform\Messaging\Models\InAppNotification;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin InAppNotification */
class NotificationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->ulid,
            'type' => $this->type,
            'title' => $this->title,
            'body' => $this->body,
            'link' => $this->linkFor($this->type),
            'read_at' => $this->read_at?->toIso8601String(),
            'created_at' => $this->created_at->toIso8601String(),
        ];
    }

    /** Where the screen opens the notification: a route path the web app knows, or null. */
    private function linkFor(string $type): ?string
    {
        return match (true) {
            $type === 'approvals.waiting', $type === 'approvals.no_approver' => '/approvals',
            str_starts_with($type, 'approvals.') => '/approvals?box=mine',
            $type === 'messaging.no_credit' => '/messages?tab=wallets',
            default => null,
        };
    }
}
