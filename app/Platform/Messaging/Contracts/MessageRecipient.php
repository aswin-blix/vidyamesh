<?php

namespace App\Platform\Messaging\Contracts;

use App\Platform\Messaging\Enums\Channel;

/**
 * A person a message can go to: a staff or organization member, or a guardian (decision 121). Messages are
 * addressed to people, never to bare numbers, so preferences and language follow them.
 */
interface MessageRecipient
{
    /** The registered recipient type, e.g. "member". */
    public function recipientType(): string;

    public function recipientId(): int;

    public function displayName(): string;

    /** The signed-in user behind them, for in-app and push; null if they have no account. */
    public function userId(): ?int;

    /** 'en', 'ta' or 'hi', or null for the school's default. */
    public function preferredLanguage(): ?string;

    /** Where this channel reaches them (mobile number, email address), or null if it cannot. */
    public function addressFor(Channel $channel): ?string;
}
