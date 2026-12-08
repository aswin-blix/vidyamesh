<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\Allocation;
use App\Modules\Books\Contracts\Posting\PaymentReceived;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;

/**
 * Dr where the money is (cash, bank, cheques in hand, gateway clearing), the whole payment.
 * Accrual: Cr Fees Receivable for demands that have accrued, Fees Received in Advance for those
 * that have not. Cash: Cr each demand's fee head account. Both: Cr Advance Fees from Students
 * for what is left over.
 */
final class PaymentReceivedRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Receipt;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof PaymentReceived);
        $lines = $this->money($event);
        foreach ($event->allocations as $a) {
            $lines->credit($a->accrued ? 'fees_receivable' : 'unearned_fees', $a->amount, $event->party);
        }

        return $lines->credit('advance_from_students', $event->advance, $event->party)->all();
    }

    public function cash(PostingEvent $event): array
    {
        assert($event instanceof PaymentReceived);
        $lines = $this->money($event);
        foreach ($event->allocations as $a) {
            $lines->credit($a->account, $a->amount, $event->party);
        }

        return $lines->credit('advance_from_students', $event->advance, $event->party)->all();
    }

    private function money(PaymentReceived $event): Lines
    {
        return (new Lines)->debit($event->into->key, Lines::sum([...array_map(fn (Allocation $a) => $a->amount, $event->allocations), $event->advance]));
    }
}
