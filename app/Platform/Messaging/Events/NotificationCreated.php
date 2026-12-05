<?php

namespace App\Platform\Messaging\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;

/**
 * A new message in a person's bell, sent to their open screens at once. It carries only the
 * ID; the screen fetches the message through the API, which checks who may read it.
 */
final readonly class NotificationCreated implements ShouldBroadcastNow
{
    public function __construct(public string $channel, public string $notificationId) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->channel);
    }

    public function broadcastAs(): string
    {
        return 'notification.created';
    }

    /** @return array{id: string} */
    public function broadcastWith(): array
    {
        return ['id' => $this->notificationId];
    }
}
