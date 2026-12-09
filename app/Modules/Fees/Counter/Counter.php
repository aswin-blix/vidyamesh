<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Payments\ChequeDetails;
use App\Modules\Fees\Payments\PaymentRequest;
use App\Modules\Fees\Payments\Payments;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Guardians\Models\Guardian;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Modules\Students\Models\Student;
use App\Platform\Access\PermissionHolders;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Messaging\Messaging;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The fee counter (decision 120; document 10, Section 10): a person opens a session with the cash
 * in the drawer, and every payment they take belongs to it, with its receipt issued in the same
 * transaction, and the family is told by message once it is recorded (decision 121). The money
 * itself goes through `Payments` (decision 118). At day end the person closes the session with the
 * cash counted by denomination; a difference needs a reason and is reported to those who record
 * the bank deposits (decision 123).
 */
final class Counter
{
    public function __construct(
        private readonly Payments $payments,
        private readonly Receipts $receipts,
        private readonly Tenancy $tenancy,
        private readonly Messaging $messaging,
        private readonly PermissionHolders $holders,
        private readonly UserDirectory $users,
    ) {}

    /** Notes and coins counted at close, by key, with their value in rupees. */
    public const DENOMINATIONS = [
        'n500' => 500, 'n200' => 200, 'n100' => 100, 'n50' => 50, 'n20' => 20, 'n10' => 10,
        'c20' => 20, 'c10' => 10, 'c5' => 5, 'c2' => 2, 'c1' => 1,
    ];

    public const DIFFERENCE_MESSAGE = 'fees.cash_difference';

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

    /**
     * What the session holds now: what it took in each mode (payments whose receipt was cancelled
     * are no longer in it), and the cash that should be in the drawer, its opening cash included.
     *
     * @return array{totals: array<string, array{count: int, amount: string}>, expected_cash: string}
     */
    public static function summary(CashierSession $session): array
    {
        $payments = Payment::query()->where('cashier_session_id', $session->id)->doesntHave('reversal')->orderBy('id')->get(['id', 'mode', 'amount']);
        $totals = [];
        foreach ($payments->groupBy(fn (Payment $p) => $p->mode->value) as $mode => $group) {
            $totals[(string) $mode] = [
                'count' => $group->count(),
                'amount' => (string) $group->reduce(fn (BigDecimal $s, Payment $p) => $s->plus((string) $p->amount), BigDecimal::zero())->toScale(2),
            ];
        }
        $cash = $totals[PaymentMode::Cash->value]['amount'] ?? '0';

        return ['totals' => $totals, 'expected_cash' => (string) BigDecimal::of((string) $session->opening_cash)->plus($cash)->toScale(2)];
    }

    /**
     * Closes the person's open session with the cash counted, in pieces of each note and coin. A
     * count that differs from what the session should hold needs a reason, and is reported. A
     * payment going in at the same moment is waited for; one after the close is refused.
     *
     * @param  array<string, int>  $pieces
     */
    public function close(array $pieces, ?string $reason): CashierSession
    {
        $open = $this->openSession() ?? throw ValidationException::withMessages(['session' => __('fees.counter.no_session')]);
        $counted = BigDecimal::zero();
        $kept = [];
        foreach (self::DENOMINATIONS as $key => $value) {
            $count = (int) ($pieces[$key] ?? 0);
            if ($count < 0) {
                throw ValidationException::withMessages(["denominations.{$key}" => __('fees.closing.pieces_invalid')]);
            }
            if ($count > 0) {
                $kept[$key] = $count;
                $counted = $counted->plus($value * $count);
            }
        }
        $reason = trim((string) $reason) ?: null;

        $session = DB::transaction(function () use ($open, $counted, $kept, $reason) {
            $session = CashierSession::query()->lockForUpdate()->findOrFail($open->id);
            if ($session->status !== CashierSession::OPEN) {
                throw ValidationException::withMessages(['session' => __('fees.counter.no_session')]);
            }
            $summary = self::summary($session);
            $expected = BigDecimal::of($summary['expected_cash']);
            if (! $counted->isEqualTo($expected) && $reason === null) {
                throw ValidationException::withMessages(['reason' => __('fees.closing.reason_needed', [
                    'expected' => DocumentFilters::inr((string) $expected), 'counted' => DocumentFilters::inr((string) $counted->toScale(2)),
                ])]);
            }
            $session->forceFill([
                'status' => CashierSession::CLOSED, 'closed_at' => CarbonImmutable::now('UTC'), 'expected_cash' => (string) $expected,
                'counted_cash' => (string) $counted->toScale(2), 'denominations' => (object) $kept, 'closing_totals' => (object) $summary['totals'],
                'difference_reason' => $counted->isEqualTo($expected) ? null : $reason,
            ])->save();

            return $session;
        });
        $this->report($session);

        return $session;
    }

    /** A difference between the cash counted and what was expected goes to those who record the bank deposits. */
    private function report(CashierSession $session): void
    {
        $difference = BigDecimal::of((string) $session->counted_cash)->minus((string) $session->expected_cash);
        if ($difference->isZero()) {
            return;
        }
        $this->messaging->toMembers($this->holders->memberships('fees.cash.deposit'))->about($session)->template(self::DIFFERENCE_MESSAGE, [
            'cashier' => $this->users->names([$session->cashier_user_id])[$session->cashier_user_id] ?? '',
            'date' => CarbonImmutable::now('Asia/Kolkata')->format('d/m/Y'),
            'expected' => DocumentFilters::inr((string) $session->expected_cash),
            'counted' => DocumentFilters::inr((string) $session->counted_cash),
            'difference' => ($difference->isNegative() ? '-' : '+').DocumentFilters::inr((string) $difference->abs()->toScale(2)),
            'reason' => (string) $session->difference_reason,
        ])->send();
    }

    private function userId(): int
    {
        return $this->tenancy->require()->userId ?? throw ValidationException::withMessages(['session' => __('fees.counter.no_session')]);
    }
}
