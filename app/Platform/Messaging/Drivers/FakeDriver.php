<?php

namespace App\Platform\Messaging\Drivers;

use App\Platform\Messaging\Contracts\ChannelDriver;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\OutgoingMessage;
use App\Platform\Messaging\SendResult;
use App\Platform\Messaging\SmsUnits;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Records a message without sending it: the only SMS, WhatsApp and voice driver in local
 * development, CI and staging, and refused in production (decision 65).
 *
 * It behaves like a provider so fallbacks can be tried by hand and in tests: a number ending
 * in 0000 is invalid, one ending in 1111 never sends a receipt, any other is delivered.
 */
final class FakeDriver implements ChannelDriver
{
    public function __construct(private readonly Channel $channel) {}

    public function channel(): Channel
    {
        return $this->channel;
    }

    public function provider(): string
    {
        return 'fake';
    }

    public function send(OutgoingMessage $message): SendResult
    {
        Log::info("Fake {$this->channel->value} message recorded, not sent.", [
            'to' => strlen($message->to) > 6 ? substr($message->to, 0, 2).str_repeat('X', strlen($message->to) - 5).substr($message->to, -3) : 'XXXX',
            'template' => $message->providerTemplate,
            'message' => app()->environment('local') ? $message->body : '[hidden outside local development]',
        ]);

        if (str_ends_with($message->to, '0000')) {
            return SendResult::failed('invalid_number', invalidAddress: true);
        }

        $units = $this->channel === Channel::Sms ? SmsUnits::count($message->body) : 1;

        return SendResult::accepted('fake-'.Str::lower((string) Str::ulid()), $units, delivered: ! str_ends_with($message->to, '1111'));
    }
}
