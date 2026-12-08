<?php

namespace App\Modules\Books\Contracts\Posting;

/**
 * Where money is, or comes from: the fee counter's cash, a bank account of the entity (counter UPI,
 * NEFT, a refund paid by transfer), cheques not yet cleared, or a payment gateway account's
 * clearing account (document 10, Section 4). IDs are the entity's bank or gateway account IDs.
 */
final readonly class PaidInto
{
    private function __construct(public string $key) {}

    public static function cash(): self
    {
        return new self('cash');
    }

    public static function bank(int $bankAccountId): self
    {
        return new self("bank:{$bankAccountId}");
    }

    public static function cheque(): self
    {
        return new self('cheques_in_hand');
    }

    public static function gateway(int $gatewayAccountId): self
    {
        return new self("gateway_clearing:{$gatewayAccountId}");
    }
}
