<?php

namespace App\Platform\Identity\Enums;

enum MemberType: string
{
    case Platform = 'platform';
    case Organization = 'organization';
    case Staff = 'staff';
    case Guardian = 'guardian';
    case Student = 'student';
}
