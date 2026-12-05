<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Contracts\ChannelDriver;
use App\Platform\Messaging\Drivers\EmailDriver;
use App\Platform\Messaging\Drivers\FakeDriver;
use App\Platform\Messaging\Drivers\FcmDriver;
use App\Platform\Messaging\Drivers\InAppDriver;
use App\Platform\Messaging\Enums\Channel;
use InvalidArgumentException;
use LogicException;

/** The driver for each channel, from config/messaging.php. */
final class ChannelDrivers
{
    /** @var array<string, ChannelDriver> */
    private array $overrides = [];

    /** For tests and for the push driver registered in its own provider. */
    public function use(ChannelDriver $driver): void
    {
        $this->overrides[$driver->channel()->value] = $driver;
    }

    public function for(Channel $channel): ChannelDriver
    {
        if (isset($this->overrides[$channel->value])) {
            return $this->overrides[$channel->value];
        }

        return match ($channel) {
            Channel::InApp => new InAppDriver,
            Channel::Email => new EmailDriver,
            default => $this->configured($channel),
        };
    }

    private function configured(Channel $channel): ChannelDriver
    {
        $name = (string) config("messaging.drivers.{$channel->value}");

        if ($channel === Channel::Push && $name === 'fcm') {
            return app(FcmDriver::class);
        }

        if ($name !== 'fake') {
            throw new InvalidArgumentException("No {$channel->value} driver named [{$name}] exists yet.");
        }

        if (app()->environment('production')) {
            throw new LogicException("The fake {$channel->value} driver records messages without sending them; it cannot run in production.");
        }

        return new FakeDriver($channel);
    }
}
