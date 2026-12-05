<?php

namespace App\Platform\Tenancy\Enums;

enum SchoolStatus: string
{
    case Setup = 'setup';
    case Active = 'active';
    case Closed = 'closed';

    public function isReachable(): bool
    {
        return $this !== self::Closed;
    }
}
