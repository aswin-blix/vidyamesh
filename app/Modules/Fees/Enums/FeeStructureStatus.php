<?php

namespace App\Modules\Fees\Enums;

/** A fee structure is a draft until the Principal approves it; approved is final (decision 112). */
enum FeeStructureStatus: string
{
    case Draft = 'draft';
    case Approved = 'approved';
}
