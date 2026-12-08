<?php

namespace App\Modules\Books\Contracts\Posting;

use App\Modules\Books\Models\Account;

/**
 * Money settling a demand: the demand's fee head account and how much, and whether the demand
 * has reached its accrual date (on accrual basis, money for one that has not is held as Fees
 * Received in Advance until it does).
 */
final readonly class Allocation
{
    public function __construct(
        public Account|string $account,
        public string $amount,
        public bool $accrued = true,
    ) {}
}
