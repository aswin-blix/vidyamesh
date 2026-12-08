<?php

namespace App\Modules\Fees\Enums;

use App\Modules\Books\Contracts\Posting\ReductionKind;
use LogicException;

/** What reduces a demand (decision 116). A reversal undoes an earlier adjustment. */
enum AdjustmentKind: string
{
    case Concession = 'concession';
    case Waiver = 'waiver';
    case WriteOff = 'write_off';
    case Reversal = 'reversal';

    /** How the books see it; a reversal reverses the entry of what it undoes instead. */
    public function reduction(): ReductionKind
    {
        return match ($this) {
            self::Concession => ReductionKind::Concession,
            self::Waiver => ReductionKind::Waiver,
            self::WriteOff => ReductionKind::WriteOff,
            self::Reversal => throw new LogicException('A reversal reverses the entry of the adjustment it undoes.'),
        };
    }
}
