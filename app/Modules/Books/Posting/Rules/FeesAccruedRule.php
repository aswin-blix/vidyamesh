<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\FeeLine;
use App\Modules\Books\Contracts\Posting\FeesAccrued;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;

/**
 * Accrual: Dr Fees Receivable (the student), or Fees Received in Advance for what was paid ahead;
 * Cr each fee head's account (income, or Caution Deposits for a deposit). Cash: nothing.
 */
final class FeesAccruedRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::System;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof FeesAccrued);
        $prepaid = Lines::sum(array_map(fn (FeeLine $l) => $l->prepaid, $event->lines));
        $lines = (new Lines)
            ->debit('fees_receivable', Lines::sum(array_map(fn (FeeLine $l) => $l->amount, $event->lines))->minus($prepaid), $event->party)
            ->debit('unearned_fees', $prepaid, $event->party);
        foreach ($event->lines as $line) {
            $lines->credit($line->account, $line->amount, $event->party);
        }

        return $lines->all();
    }

    public function cash(PostingEvent $event): array
    {
        return [];
    }
}
