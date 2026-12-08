<?php

namespace App\Modules\Fees\Payments;

use Carbon\CarbonImmutable;

/**
 * What the counter writes down about a cheque or demand draft (decision 122): the bank it is drawn
 * on and the date on it, which may be up to 90 days after the day it is received (post-dated) and
 * not more than three months before it (a cheque older than that is stale). The number is the
 * payment's reference.
 */
final readonly class ChequeDetails
{
    public function __construct(
        public ?string $bankName,
        public CarbonImmutable $chequeDate,
    ) {}
}
