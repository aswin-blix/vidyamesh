<?php

namespace App\Platform\Messaging\Contracts;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\OutgoingMessage;
use App\Platform\Messaging\SendResult;

/** Hands one message to a provider. Delivery receipts arrive later through DeliveryReceipts. */
interface ChannelDriver
{
    public function channel(): Channel;

    /** A short provider name stored with each message, e.g. "fake" or "fcm". */
    public function provider(): string;

    public function send(OutgoingMessage $message): SendResult;
}
