<?php

namespace App\Modules\Fees\Enums;

/** How a late fee grows (document 10, Section 3.4; decision 114). */
enum LateFeeMode: string
{
    /** One amount once the grace days are over. */
    case Flat = 'flat';
    /** An amount for each day late after the grace days. */
    case PerDay = 'per_day';
    /** An amount for more than so many days late, the highest slab reached. */
    case Slab = 'slab';
}
