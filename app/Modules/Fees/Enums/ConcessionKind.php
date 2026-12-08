<?php

namespace App\Modules\Fees\Enums;

/** What a concession is for (SPEC K; decision 114). */
enum ConcessionKind: string
{
    case Sibling = 'sibling';
    case StaffWard = 'staff_ward';
    case Merit = 'merit';
    case Rte = 'rte';
    case Need = 'need';
    case Other = 'other';
}
