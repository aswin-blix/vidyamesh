<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\Allocation;
use App\Modules\Books\Contracts\Posting\FeeLine;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Contracts\Posting\RefundApproved;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;
use Brick\Math\BigDecimal;
use LogicException;

/**
 * Accrual: Dr what the refund comes out of; Cr Fees Receivable (or Fees Received in Advance) for
 * what is set against the student's demands, and Refunds Payable for the rest (document 10,
 * worked example 3). Cash: only the set-off, out of the first of what the refund comes out of,
 * Cr the demands' fee head accounts; the rest is posted when it is paid.
 */
final class RefundApprovedRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Journal;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof RefundApproved);
        $from = Lines::sum(array_map(fn (FeeLine $l) => $l->amount, $event->from));
        $settled = Lines::sum(array_map(fn (Allocation $a) => $a->amount, $event->settles));
        if ($settled->isGreaterThan($from)) {
            throw new LogicException('A refund cannot settle more than it comes out of.');
        }
        $lines = new Lines;
        foreach ($event->from as $line) {
            $lines->debit($line->account, $line->amount, $event->party);
        }
        foreach ($event->settles as $a) {
            $lines->credit($a->accrued ? 'fees_receivable' : 'unearned_fees', $a->amount, $event->party);
        }

        return $lines->credit('refunds_payable', $from->minus($settled), $event->party)->all();
    }

    public function cash(PostingEvent $event): array
    {
        assert($event instanceof RefundApproved);
        $left = Lines::sum(array_map(fn (Allocation $a) => $a->amount, $event->settles));
        $lines = new Lines;
        foreach ($event->from as $line) {
            $take = BigDecimal::min($left, BigDecimal::of($line->amount));
            $lines->debit($line->account, $take, $event->party);
            $left = $left->minus($take);
        }
        if ($left->isPositive()) {
            throw new LogicException('A refund cannot settle more than it comes out of.');
        }
        foreach ($event->settles as $a) {
            $lines->credit($a->account, $a->amount, $event->party);
        }

        return $lines->all();
    }
}
