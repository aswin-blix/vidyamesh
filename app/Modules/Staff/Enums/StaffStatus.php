<?php

namespace App\Modules\Staff\Enums;

enum StaffStatus: string
{
    case Active = 'active';
    case Relieved = 'relieved';
    // Taken back, as when an import is rolled back (decision 105); left out of everything.
    case Cancelled = 'cancelled';
}
