<?php

namespace Tests\Support;

use App\Platform\Messaging\Contracts\ChannelDriver;
use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\OutgoingMessage;
use App\Platform\Messaging\SendResult;

/** Keeps what it is handed, and answers as told. */
class RecordingDriver implements ChannelDriver
{
    /** @var list<OutgoingMessage> */
    public array $sent = [];

    public function __construct(private readonly Channel $channel, private readonly ?SendResult $answer = null) {}

    public function channel(): Channel
    {
        return $this->channel;
    }

    public function provider(): string
    {
        return 'recording';
    }

    public function send(OutgoingMessage $message): SendResult
    {
        $this->sent[] = $message;

        return $this->answer ?? SendResult::accepted('rec-'.count($this->sent), delivered: true);
    }
}
