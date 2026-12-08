<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\FeesReduced;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Contracts\Posting\ReductionKind;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;

/**
 * Accrual: Dr Fee Concessions (a concession or waiver) or Bad Debts Written Off (a write-off);
 * Cr Fees Receivable (the student). Cash: nothing, the income was never recorded.
 */
final class FeesReducedRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Journal;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof FeesReduced);

        return (new Lines)
            ->debit($event->reduction === ReductionKind::WriteOff ? 'bad_debts' : 'fee_concessions', $event->amount, $event->party)
            ->credit('fees_receivable', $event->amount, $event->party)
            ->all();
    }

    public function cash(PostingEvent $event): array
    {
        return [];
    }
}
