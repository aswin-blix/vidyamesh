<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\Books\Models\Account;

/**
 * An amount on a fee head's account: the head's income account, or Caution Deposits for a
 * refundable deposit (decision 111). For a demand reaching its accrual date, `prepaid` is what
 * was paid on it before then and held as Fees Received in Advance.
 */
final readonly class FeeLine
{
    public function __construct(
        public Account|string $account,
        public string $amount,
        public string $prepaid = '0.00',
    ) {}
}
