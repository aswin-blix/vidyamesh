<?php

namespace App\Modules\Students\Enums;

/** A student's standing in one academic year. Only `enrolled` is set until promotion and withdrawal (Phase 2 M5). */
enum EnrollmentStatus: string
{
    case Enrolled = 'enrolled';
    case Promoted = 'promoted';
    case Detained = 'detained';
    case Withdrawn = 'withdrawn';
    case TransferredOut = 'transferred_out';
    // An admission taken back, as when an import is rolled back (decision 104); left out of everything.
    case Cancelled = 'cancelled';
}
