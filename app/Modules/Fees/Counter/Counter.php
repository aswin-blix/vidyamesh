<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Payments\ChequeDetails;
use App\Modules\Fees\Payments\PaymentRequest;
use App\Modules\Fees\Payments\Payments;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fee counter (decision 120; document 10, Section 10): a person opens a session with the cash
 * in the drawer, and every payment they take belongs to it, with its receipt issued in the same
 * transaction, and the family is told by message once it is recorded (decision 121). The money
 * itself goes through `Payments` (decision 118).
 */
final class Counter
{
    public function __construct(
        private readonly Payments $payments,
        private readonly Receipts $receipts,
        private readonly Tenancy $tenancy,
    ) {}

    /** The person's open session here, if any. */
    public function openSession(): ?CashierSession
    {
        return CashierSession::query()->where('cashier_user_id', $this->userId())->where('status', CashierSession::OPEN)->first();
    }

    /** Opens a session with the cash in the drawer; one at a time. */
    public function open(string $openingCash): CashierSession
    {
        if ($this->openSession() !== null) {
            throw ValidationException::withMessages(['session' => __('fees.counter.already_open')]);
        }
        try {
            return CashierSession::query()->create([
                'cashier_user_id' => $this->userId(), 'opened_at' => CarbonImmutable::now('UTC'), 'opening_cash' => $openingCash, 'status' => CashierSession::OPEN,
            ]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['session' => __('fees.counter.already_open')]);
        }
    }

    /**
     * Takes a payment in the person's open session and issues its receipt, all in one
     * transaction. The same key again answers the receipt already issued.
     *
     * @param  list<Student>  $students
     * @param  list<array{due: string, amount: string}>|null  $allocate
     */
    public function collect(array $students, LegalEntity $entity, string $amount, PaymentMode $mode, string $key, ?BankAccount $bank = null,
        ?string $reference = null, ?Guardian $payer = null, ?string $remarks = null, ?array $allocate = null, string $language = 'en', ?ChequeDetails $cheque = null): Receipt
    {
        $session = $this->openSession() ?? throw ValidationException::withMessages(['session' => __('fees.counter.no_session')]);

        $already = Receipt::query()->whereHas('payment', fn ($q) => $q->where('idempotency_key', $key))->exists();
        $receipt = DB::transaction(function () use ($students, $entity, $amount, $mode, $key, $bank, $reference, $payer, $remarks, $allocate, $language, $session, $cheque) {
            $payment = $this->payments->receive(new PaymentRequest(
                students: $students, entity: $entity, amount: $amount, mode: $mode, receivedOn: FeeDay::today(), idempotencyKey: $key,
                bankAccountId: $bank?->id, reference: $reference, payer: $payer, remarks: $remarks, allocate: $allocate, cashierSessionId: $session->id,
                cheque: $mode->isCheque() ? $cheque : null,
            ));

            return $this->receipts->issue($payment, $language);
        });
        // The family hears of it once the money is recorded; a retry of the same payment sends nothing more (decision 121).
        if (! $already) {
            $this->receipts->send($receipt);
        }

        return $receipt;
    }

    private function userId(): int
    {
        return $this->tenancy->require()->userId ?? throw ValidationException::withMessages(['session' => __('fees.counter.no_session')]);
    }
}
