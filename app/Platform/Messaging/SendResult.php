<?php

namespace App\Platform\Messaging;

/** What a provider said when it was handed a message. */
final readonly class SendResult
{
    private function __construct(
        public bool $accepted,
        public ?string $providerMessageId,
        public int $units,
        public ?string $error,
        public bool $invalidAddress,
        public bool $delivered,
    ) {}

    /** Taken by the provider; a receipt follows unless it is already delivered (in-app, email). */
    public static function accepted(?string $providerMessageId, int $units = 1, bool $delivered = false): self
    {
        return new self(true, $providerMessageId, $units, null, false, $delivered);
    }

    public static function failed(string $error, bool $invalidAddress = false): self
    {
        return new self(false, null, 0, $error, $invalidAddress, false);
    }
}
