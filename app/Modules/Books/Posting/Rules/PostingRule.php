<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Line;

/**
 * What one kind of event debits and credits (document 10, Section 5): on accrual basis (5.1) and on
 * cash basis (5.2), for its own kind of event. No lines means nothing is posted.
 */
interface PostingRule
{
    public function voucher(): VoucherType;

    /**
     * @return list<Line>
     */
    public function accrual(PostingEvent $event): array;

    /**
     * @return list<Line>
     */
    public function cash(PostingEvent $event): array;
}
