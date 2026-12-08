<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\ChequeCleared;
use App\Modules\Books\Contracts\Posting\PaidInto;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;

/**
 * Both bases: Dr the bank account; Cr Cheques in Hand.
 */
final class ChequeClearedRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Contra;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof ChequeCleared);

        return (new Lines)->debit(PaidInto::bank($event->bankAccountId)->key, $event->amount)->credit('cheques_in_hand', $event->amount)->all();
    }

    public function cash(PostingEvent $event): array
    {
        return $this->accrual($event);
    }
}
