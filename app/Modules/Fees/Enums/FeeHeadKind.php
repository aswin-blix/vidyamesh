<?php

namespace App\Modules\Fees\Enums;

/** What a fee head is (document 04, Section 8): charged by the period, once, a refundable deposit, a fine, or a charge from another module. */
enum FeeHeadKind: string
{
    case Recurring = 'recurring';
    case OneTime = 'one_time';
    case Deposit = 'deposit';
    case Fine = 'fine';
    case Charge = 'charge';

    /** A deposit is held for the student, a liability; every other fee is income. */
    public function accountKind(): string
    {
        return $this === self::Deposit ? 'liability' : 'income';
    }
}
