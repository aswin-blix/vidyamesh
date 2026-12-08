<?php

namespace App\Modules\Guardians\Messaging;

use App\Modules\Guardians\Models\Guardian;
use App\Platform\Messaging\Contracts\MessageRecipient;
use App\Platform\Messaging\Enums\Channel;

/**
 * A guardian as someone messages go to (decision 121): reached by their own mobile number and
 * email in their language. Guardians have no app accounts until the parent app (Phase 3a), so
 * nothing in-app or by push yet. Other modules find one through the messaging registry by the
 * type `guardian` and the guardian's internal ID.
 */
final readonly class GuardianRecipient implements MessageRecipient
{
    public const TYPE = 'guardian';

    private function __construct(private Guardian $guardian) {}

    public static function find(int $guardianId): ?self
    {
        $guardian = Guardian::query()->find($guardianId);

        return $guardian === null ? null : new self($guardian);
    }

    public function recipientType(): string
    {
        return self::TYPE;
    }

    public function recipientId(): int
    {
        return $this->guardian->id;
    }

    public function displayName(): string
    {
        return $this->guardian->full_name;
    }

    public function userId(): ?int
    {
        return null;
    }

    public function preferredLanguage(): string
    {
        return $this->guardian->language->value;
    }

    public function addressFor(Channel $channel): ?string
    {
        return match ($channel) {
            Channel::Email => $this->guardian->email,
            Channel::Sms, Channel::WhatsApp, Channel::Voice => $this->guardian->mobile,
            Channel::InApp, Channel::Push => null,
        };
    }
}
