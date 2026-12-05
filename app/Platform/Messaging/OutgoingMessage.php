<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;

/** What a driver needs to send one message. */
final readonly class OutgoingMessage
{
    /**
     * @param  ?string  $providerTemplate  the DLT template ID or approved WhatsApp template name
     * @param  array<string, string>  $variables  the filled-in values, for providers that take them apart from the text
     */
    public function __construct(
        public string $id,
        public Channel $channel,
        public string $to,
        public ?string $subject,
        public string $body,
        public string $language,
        public ?string $providerTemplate = null,
        public array $variables = [],
    ) {}
}
