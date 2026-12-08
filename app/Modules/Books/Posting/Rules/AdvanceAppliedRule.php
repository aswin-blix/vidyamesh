<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\AdvanceApplied;
use App\Modules\Books\Contracts\Posting\Allocation;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;

/**
 * Dr Advance Fees from Students (the student). Accrual: Cr Fees Receivable, or Fees Received in
 * Advance for a demand not yet accrued. Cash: Cr each demand's fee head account.
 */
final class AdvanceAppliedRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Journal;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof AdvanceApplied);
        $lines = $this->advance($event);
        foreach ($event->allocations as $a) {
            $lines->credit($a->accrued ? 'fees_receivable' : 'unearned_fees', $a->amount, $event->party);
        }

        return $lines->all();
    }

    public function cash(PostingEvent $event): array
    {
        assert($event instanceof AdvanceApplied);
        $lines = $this->advance($event);
        foreach ($event->allocations as $a) {
            $lines->credit($a->account, $a->amount, $event->party);
        }

        return $lines->all();
    }

    private function advance(AdvanceApplied $event): Lines
    {
        return (new Lines)->debit('advance_from_students', Lines::sum(array_map(fn (Allocation $a) => $a->amount, $event->allocations)), $event->party);
    }
}
