<?php

namespace App\Platform\Messaging\Events;

use App\Platform\Messaging\Enums\Channel;

/**
 * A provider said a number or address does not exist. The module that owns the person
 * (guardians in Phase 2) flags it on their record.
 */
final readonly class AddressReportedInvalid
{
    public function __construct(
        public string $recipientType,
        public int $recipientId,
        public Channel $channel,
    ) {}
}
