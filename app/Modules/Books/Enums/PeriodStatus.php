<?php

namespace App\Modules\Books\Enums;

/** A month of the books: open for entries, or locked for good (decision 110). */
enum PeriodStatus: string
{
    case Open = 'open';
    case Locked = 'locked';
}
