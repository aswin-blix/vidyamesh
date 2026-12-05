<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Enums\Priority;

/** What a driver needs to send one message. */
final readonly class OutgoingMessage
{
    /**
     * @param  ?string  $providerTemplate  the DLT template ID or approved WhatsApp template name
     * @param  array<string, string>  $variables  the filled-in values, for providers that take them apart from the text
     * @param  array<string, mixed>  $data  what an app needs to open the record (push)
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
        public Priority $priority = Priority::Normal,
        public array $data = [],
    ) {}
}
