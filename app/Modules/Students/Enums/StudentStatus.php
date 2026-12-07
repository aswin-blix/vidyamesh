<?php

namespace App\Modules\Students\Enums;

/** Where a student stands with the school. Only `active` is set until withdrawal and TC (Phase 2 M5). */
enum StudentStatus: string
{
    case Active = 'active';
    case Withdrawn = 'withdrawn';
    case StruckOff = 'struck_off';
    case Transferred = 'transferred';
    case Alumni = 'alumni';
    // An admission taken back, as when an import is rolled back (decision 104); left out of everything.
    case Cancelled = 'cancelled';
}
