<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\FeeLine;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Contracts\Posting\RefundPaid;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;

/**
 * Accrual: Dr Refunds Payable; Cr cash or the bank account. Cash: Dr what the refund comes out of;
 * Cr cash or the bank account.
 */
final class RefundPaidRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Payment;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof RefundPaid);
        $total = Lines::sum(array_map(fn (FeeLine $l) => $l->amount, $event->from));

        return (new Lines)->debit('refunds_payable', $total, $event->party)->credit($event->paidFrom->key, $total)->all();
    }

    public function cash(PostingEvent $event): array
    {
        assert($event instanceof RefundPaid);
        $lines = new Lines;
        foreach ($event->from as $line) {
            $lines->debit($line->account, $line->amount, $event->party);
        }

        return $lines->credit($event->paidFrom->key, Lines::sum(array_map(fn (FeeLine $l) => $l->amount, $event->from)))->all();
    }
}
