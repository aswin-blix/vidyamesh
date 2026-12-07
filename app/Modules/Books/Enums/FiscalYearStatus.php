<?php

namespace App\Modules\Books\Enums;

/** A fiscal year. Closing comes with year-end closing (Phase 4b); until then a year is open. */
enum FiscalYearStatus: string
{
    case Open = 'open';
    case Closing = 'closing';
    case Closed = 'closed';
}
