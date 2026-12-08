<?php

namespace App\Modules\Fees\Enums;

/** Where a demand stands (decision 116), worked out from its amounts; cancelled is final. */
enum DemandStatus: string
{
    case Open = 'open';
    case PartPaid = 'part_paid';
    case Paid = 'paid';
    /** Nothing is left to pay and nothing was paid: concessions or waivers took it all. */
    case Waived = 'waived';
    /** No longer charged, while nothing was paid on it. */
    case Cancelled = 'cancelled';
}
