<?php

namespace App\Platform\Messaging\Recipients;

use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Messaging\Contracts\MessageRecipient;
use App\Platform\Messaging\Enums\Channel;

/** A staff or organization member, reached through their account's mobile number and email. */
final readonly class MemberRecipient implements MessageRecipient
{
    public const TYPE = 'member';

    private function __construct(private Membership $membership, private User $user) {}

    /** An active membership visible here (this school's, or the organization's). */
    public static function find(int $membershipId): ?self
    {
        $membership = Membership::query()->whereKey($membershipId)->where('status', MembershipStatus::Active->value)->first();
        $user = $membership === null ? null : app(UserDirectory::class)->find($membership->user_id);

        return $membership === null || $user === null ? null : new self($membership, $user);
    }

    public function recipientType(): string
    {
        return self::TYPE;
    }

    public function recipientId(): int
    {
        return $this->membership->id;
    }

    public function displayName(): string
    {
        return $this->user->name;
    }

    public function userId(): int
    {
        return $this->user->id;
    }

    public function preferredLanguage(): string
    {
        return $this->user->locale;
    }

    public function addressFor(Channel $channel): ?string
    {
        return match ($channel) {
            Channel::InApp => (string) $this->user->id,
            Channel::Email => $this->user->email,
            Channel::Sms, Channel::WhatsApp, Channel::Voice => $this->user->mobile,
            Channel::Push => app(DeviceRegistry::class)->hasPushToken($this->user->id) ? (string) $this->user->id : null,
        };
    }
}
