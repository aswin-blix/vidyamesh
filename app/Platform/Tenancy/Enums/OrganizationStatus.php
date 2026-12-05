<?php

namespace App\Platform\Tenancy\Enums;

enum OrganizationStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Grace = 'grace';
    case Suspended = 'suspended';
    case Leaving = 'leaving';
    case Deleted = 'deleted';

    /** The workspace can be opened at all. */
    public function isReachable(): bool
    {
        return ! in_array($this, [self::Pending, self::Deleted], true);
    }

    /** Staff may only read; nothing can be changed. */
    public function isReadOnly(): bool
    {
        return in_array($this, [self::Suspended, self::Leaving], true);
    }
}
