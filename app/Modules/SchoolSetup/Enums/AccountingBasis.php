<?php

namespace App\Modules\SchoolSetup\Enums;

/** Chosen per legal entity with the auditor (decision 5). */
enum AccountingBasis: string
{
    case Accrual = 'accrual';
    case Cash = 'cash';
}
