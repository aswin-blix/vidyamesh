<?php

namespace App\Platform\Messaging\Drivers;

use App\Platform\Messaging\Contracts\ChannelDriver;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Models\InAppNotification;
use App\Platform\Messaging\OutgoingMessage;
use App\Platform\Messaging\SendResult;

/** Puts the message in the person's inbox in this school (the bell). Delivered at once. */
final class InAppDriver implements ChannelDriver
{
    /** @param array<string, mixed> $data what the screen needs to open the record, set by the pipeline */
    public function __construct(private array $data = []) {}

    public function channel(): Channel
    {
        return Channel::InApp;
    }

    public function provider(): string
    {
        return 'in_app';
    }

    /** @param array<string, mixed> $data */
    public function withData(array $data): self
    {
        return new self($data);
    }

    public function send(OutgoingMessage $message): SendResult
    {
        $notification = InAppNotification::query()->create([
            'user_id' => (int) $message->to,
            'type' => $this->data['type'] ?? 'message',
            'title' => $message->subject ?? mb_substr($message->body, 0, 200),
            'body' => $message->body,
            'data' => $this->data,
        ]);

        return SendResult::accepted($notification->ulid, delivered: true);
    }
}
