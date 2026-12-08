<?php

namespace App\Modules\Fees\Payments;

use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use Carbon\CarbonImmutable;

/**
 * Money received, as the counter (M4) or the gateway (M5) hands it to `Payments` (decision 118).
 * `students`: one, or a family's, the first keeping what is left over; more than one needs the
 * guardian who pays, linked to each. `allocate`: the dues to settle and how much of each, when the
 * person taking the money chose them (its own permission, checked by the caller); otherwise the
 * dues that have fallen due by `receivedOn` in the school's order. `idempotencyKey`: the same key
 * again answers the payment already recorded, so a second submit or a retried webhook records
 * nothing twice. `cashierSessionId`: the counter session it was taken in (decision 120), which
 * must be open; none for online payments and the demo's. `cheque`: the bank and the date on a
 * cheque or draft (decision 122); without it, the day received and no bank.
 */
final readonly class PaymentRequest
{
    /**
     * @param  list<Student>  $students
     * @param  list<array{due: string, amount: string}>|null  $allocate  due: a demand's public ID
     */
    public function __construct(
        public array $students,
        public LegalEntity $entity,
        public string $amount,
        public PaymentMode $mode,
        public CarbonImmutable $receivedOn,
        public string $idempotencyKey,
        public ?int $bankAccountId = null,
        public ?string $reference = null,
        public ?Guardian $payer = null,
        public ?string $remarks = null,
        public ?array $allocate = null,
        public ?int $cashierSessionId = null,
        public ?ChequeDetails $cheque = null,
    ) {}
}
