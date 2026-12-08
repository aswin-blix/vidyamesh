<?php

namespace App\Modules\Fees\Enums;

/** From when a fee plan charges a student (decision 113). */
enum PlanBasis: string
{
    /** From the student's first day of the year: part-year fee heads are charged pro-rata. */
    case Joined = 'joined';
    /** Taking over from another plan: only installments that accrue on or after its first day. */
    case Moved = 'moved';
}
