<?php

namespace App\Modules\Staff\Enums;

enum StaffStatus: string
{
    case Active = 'active';
    case Relieved = 'relieved';
}
