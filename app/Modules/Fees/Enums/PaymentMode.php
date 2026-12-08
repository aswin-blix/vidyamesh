<?php

namespace App\Modules\Fees\Enums;

use App\Modules\Books\Contracts\Posting\PaidInto;

/** How money was paid (decision 118; document 10, Section 3.5). Online payments come with the gateway (M5). */
enum PaymentMode: string
{
    case Cash = 'cash';
    case UpiQr = 'upi_qr';
    case Cheque = 'cheque';
    case Dd = 'dd';
    case Neft = 'neft';
    case Pos = 'pos';
    case Challan = 'challan';

    /** Money that goes straight into one of the entity's bank accounts, which the payment names. */
    public function intoBank(): bool
    {
        return in_array($this, [self::UpiQr, self::Neft, self::Pos, self::Challan], true);
    }

    /** A cheque or demand draft, which goes into the cheque register until it clears (decision 122). */
    public function isCheque(): bool
    {
        return $this === self::Cheque || $this === self::Dd;
    }

    /** Where the books put the money: the counter's cash, cheques (and drafts) in hand until cleared, or the bank. */
    public function paidInto(?int $bankAccountId): PaidInto
    {
        return match (true) {
            $this === self::Cash => PaidInto::cash(),
            $this === self::Cheque, $this === self::Dd => PaidInto::cheque(),
            default => PaidInto::bank((int) $bankAccountId),
        };
    }
}
