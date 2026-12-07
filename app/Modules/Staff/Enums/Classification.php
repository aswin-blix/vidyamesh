<?php

namespace App\Modules\Staff\Enums;

/**
 * A teacher's classification as boards and inspectors ask it (SPEC 5.2): nursery (NTT), primary
 * (PRT), trained graduate (TGT), post-graduate (PGT), or other.
 */
enum Classification: string
{
    case Ntt = 'ntt';
    case Prt = 'prt';
    case Tgt = 'tgt';
    case Pgt = 'pgt';
    case Other = 'other';
}
