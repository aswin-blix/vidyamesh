<?php

namespace App\Modules\Fees\Enums;

/** How a fee head's amount for the year is split into installments (decision 112; SPEC K). */
enum InstallmentSchedule: string
{
    case Annual = 'annual';
    case Terms = 'terms';
    case Quarterly = 'quarterly';
    case Monthly = 'monthly';
}
