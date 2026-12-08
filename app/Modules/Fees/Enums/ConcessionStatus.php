<?php

namespace App\Modules\Fees\Enums;

/** Where a student's concession stands (decision 114). Only an approved one reduces fees. */
enum ConcessionStatus: string
{
    case Waiting = 'waiting';
    case Approved = 'approved';
    case Rejected = 'rejected';
    /** The request was withdrawn, or closed because something it named changed. */
    case Withdrawn = 'withdrawn';
}
