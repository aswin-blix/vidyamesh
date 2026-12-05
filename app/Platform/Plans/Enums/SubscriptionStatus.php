<?php

namespace App\Platform\Plans\Enums;

enum SubscriptionStatus: string
{
    case Trial = 'trial';
    case Active = 'active';
    /** Past its end: normal use with warnings, until the grace period ends. */
    case Grace = 'grace';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    /** The organization's current subscription (one at most). */
    public function isCurrent(): bool
    {
        return in_array($this, [self::Trial, self::Active, self::Grace], true);
    }

    /** @return list<string> */
    public static function currentValues(): array
    {
        return [self::Trial->value, self::Active->value, self::Grace->value];
    }
}
