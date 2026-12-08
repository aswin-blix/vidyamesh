<?php

namespace App\Modules\Books\Contracts\Posting;

/** Why a demand is reduced (document 10, Section 3.1): a concession or waiver is a fee concession; a write-off a bad debt. */
enum ReductionKind: string
{
    case Concession = 'concession';
    case Waiver = 'waiver';
    case WriteOff = 'write_off';
}
