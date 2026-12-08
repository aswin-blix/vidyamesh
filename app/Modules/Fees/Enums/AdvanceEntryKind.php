<?php

namespace App\Modules\Fees\Enums;

/** A movement of a student's advance balance (decision 118): money left over from a payment, or the balance applied to dues. */
enum AdvanceEntryKind: string
{
    case Credit = 'credit';
    case Debit = 'debit';
    // What a payment left over, taken back when its receipt was cancelled (decision 121).
    case Reversal = 'reversal';
}
