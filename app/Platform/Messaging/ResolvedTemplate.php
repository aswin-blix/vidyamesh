<?php

namespace App\Platform\Messaging;

/** The text to send on one channel in one language, and where it came from. */
final readonly class ResolvedTemplate
{
    public function __construct(
        public ?string $subject,
        public string $body,
        public string $language,
        public ?int $version,
        public ?string $providerTemplate,
    ) {}
}
