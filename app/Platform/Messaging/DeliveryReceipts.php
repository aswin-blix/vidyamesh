<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\MessageStatus;
use App\Platform\Messaging\Models\Message;
use Carbon\CarbonImmutable;

/**
 * Delivery receipts. Providers' webhooks call record() when they report back (their
 * endpoints arrive with the first real provider); expireOverdue() treats a missing
 * receipt as a failure and moves to the next channel.
 */
final class DeliveryReceipts
{
    public function __construct(private readonly Pipeline $pipeline) {}

    public function record(Message $message, bool $delivered, ?string $error = null): void
    {
        if ($message->status !== MessageStatus::Sent) {
            return;
        }

        if ($delivered) {
            $message->forceFill(['status' => MessageStatus::Delivered, 'delivered_at' => CarbonImmutable::now()])->save();

            return;
        }

        $message->forceFill(['status' => MessageStatus::Failed, 'error_code' => $error ?? 'undelivered'])->save();
        $this->pipeline->fallBackFrom($message);
    }

    /** In the current school: messages still waiting for a receipt past their channel's wait. Returns how many moved on. */
    public function expireOverdue(CarbonImmutable $now): int
    {
        $moved = 0;

        /** @var array<string, int> $waits */
        $waits = config('messaging.receipt_wait_minutes');

        foreach ($waits as $channel => $minutes) {
            if ((Channel::tryFrom($channel)?->isPaid() ?? false) === false || $minutes <= 0) {
                continue;
            }

            Message::query()
                ->where('status', MessageStatus::Sent->value)
                ->where('channel', $channel)
                ->where('sent_at', '<', $now->subMinutes($minutes))
                ->orderBy('id')
                ->each(function (Message $message) use (&$moved): void {
                    $this->record($message, false, 'no_receipt');
                    $moved++;
                });
        }

        return $moved;
    }
}
