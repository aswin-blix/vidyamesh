<?php

namespace App\Platform\Identity\Enums;

enum MembershipStatus: string
{
    case Invited = 'invited';
    case Active = 'active';
    case Suspended = 'suspended';
    case Ended = 'ended';
}
