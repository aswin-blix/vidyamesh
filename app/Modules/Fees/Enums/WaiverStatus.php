<?php

namespace App\Modules\Fees\Enums;

/** Where a waiver or write-off stands (decision 117). Only an approved one reduces the due. */
enum WaiverStatus: string
{
    case Waiting = 'waiting';
    case Approved = 'approved';
    case Rejected = 'rejected';
    /** Withdrawn by the one who asked, or left to expire. */
    case Withdrawn = 'withdrawn';
}
