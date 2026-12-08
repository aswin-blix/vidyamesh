<?php

namespace App\Modules\Books\Posting\Rules;

use App\Modules\Books\Contracts\Posting\GatewaySettled;
use App\Modules\Books\Contracts\Posting\PaidInto;
use App\Modules\Books\Contracts\Posting\PostingEvent;
use App\Modules\Books\Enums\VoucherType;
use App\Modules\Books\Posting\Lines;
use Brick\Math\BigDecimal;
use LogicException;

/**
 * Both bases: Dr the bank account (what arrived), Dr Payment Gateway Charges (the fee and its GST);
 * Cr the gateway's clearing account (the gross).
 */
final class GatewaySettledRule implements PostingRule
{
    public function voucher(): VoucherType
    {
        return VoucherType::Contra;
    }

    public function accrual(PostingEvent $event): array
    {
        assert($event instanceof GatewaySettled);
        $charges = Lines::sum([$event->fee, $event->gst]);
        $net = BigDecimal::of($event->gross)->minus($charges);
        if ($net->isNegative()) {
            throw new LogicException('A settlement cannot charge more than it collected.');
        }

        return (new Lines)
            ->debit(PaidInto::bank($event->bankAccountId)->key, $net)
            ->debit('gateway_charges', $charges)
            ->credit(PaidInto::gateway($event->gatewayAccountId)->key, $event->gross)
            ->all();
    }

    public function cash(PostingEvent $event): array
    {
        return $this->accrual($event);
    }
}
