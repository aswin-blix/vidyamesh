<?php

namespace App\Modules\Fees\Payments;

use App\Modules\Books\Contracts\Posting\Allocation as BooksAllocation;
use App\Modules\Books\Contracts\Posting\PaymentReceived;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\AdvanceEntryKind;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Support\BooksStart;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Guardians\Models\GuardianLink;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\Students\Models\Student;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Money received against a student's (or a family's) dues (decision 118; document 10, Section
 * 3.5): the only writer of `payments` and `payment_allocations` from a payment, and of a cheque's
 * first line in the register (decision 122). In one
 * transaction, holding the students' rows: their advance balance is first applied to what has
 * fallen due; the payment settles dues in the school's order (or as chosen); what is left over is
 * a credit to the first student's advance balance; and the money goes into the books, one entry a
 * student, unless it was received before the entity's books start.
 */
final class Payments
{
    public function __construct(
        private readonly Demands $demands,
        private readonly Advances $advances,
        private readonly Postings $postings,
        private readonly Tenancy $tenancy,
    ) {}

    public function receive(PaymentRequest $request): Payment
    {
        $existing = Payment::query()->where('idempotency_key', $request->idempotencyKey)->first();
        if ($existing !== null) {
            return $this->same($existing, $request);
        }
        $amount = $this->check($request);

        try {
            return DB::transaction(fn () => $this->record($request, $amount));
        } catch (UniqueConstraintViolationException) {
            // Another request with the key won the race: answer what it recorded.
            return $this->same(Payment::query()->where('idempotency_key', $request->idempotencyKey)->firstOrFail(), $request);
        }
    }

    private function record(PaymentRequest $request, BigDecimal $amount): Payment
    {
        $entity = $request->entity;
        $ids = array_map(fn (Student $s) => $s->id, $request->students);
        $students = [];
        foreach (Student::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $student) {
            $students[$student->id] = $student;
        }
        $first = $students[$ids[0]];

        // What the advance balances can settle goes first, so a payment never adds to a balance that is owed.
        foreach ($ids as $id) {
            $this->advances->applyFor($students[$id], $entity);
        }

        $open = FeeDemand::query()->whereIn('student_id', $ids)->where('legal_entity_id', $entity->id)
            ->whereIn('status', [DemandStatus::Open->value, DemandStatus::PartPaid->value])
            ->with(['head.account', 'adjustments'])->orderBy('id')->lockForUpdate()->get();
        $plan = $request->allocate === null ? $this->inOrder($open, $request, $amount) : $this->chosen($open, $request->allocate, $amount);

        $start = BooksStart::of($entity);
        $inBooks = $start !== null && $request->receivedOn->gte($start);
        $payment = Payment::query()->create([
            'legal_entity_id' => $entity->id, 'student_id' => $first->id, 'payer_guardian_id' => $request->payer?->id,
            'amount' => (string) $amount->toScale(2), 'mode' => $request->mode, 'bank_account_id' => $request->mode->intoBank() ? $request->bankAccountId : null,
            'reference_no' => $request->reference, 'received_on' => $request->receivedOn->toDateString(), 'idempotency_key' => $request->idempotencyKey,
            'remarks' => $request->remarks, 'in_books' => $inBooks, 'collected_by' => $this->tenancy->require()->userId,
            'cashier_session_id' => $request->cashierSessionId,
        ]);
        if ($request->mode->isCheque()) {
            Cheque::query()->create([
                'payment_id' => $payment->id, 'bank_name' => $request->cheque?->bankName,
                'cheque_date' => ($request->cheque->chequeDate ?? $request->receivedOn)->toDateString(), 'status' => Cheque::RECEIVED,
            ]);
        }

        $lines = [];
        $left = $amount;
        foreach ($plan as [$demand, $take]) {
            PaymentAllocation::query()->create([
                'payment_id' => $payment->id, 'fee_demand_id' => $demand->id, 'student_id' => $demand->student_id, 'amount' => $take, 'before_accrual' => $demand->accrued_at === null,
            ]);
            $lines[$demand->student_id][] = new BooksAllocation($demand->head->account, $take, accrued: $demand->accrued_at !== null);
            $this->demands->settle($demand, $take);
            $left = $left->minus($take);
        }
        $advance = (string) $left->toScale(2);
        if ($left->isPositive()) {
            StudentAdvanceEntry::query()->create([
                'student_id' => $first->id, 'legal_entity_id' => $entity->id, 'kind' => AdvanceEntryKind::Credit, 'amount' => $advance, 'payment_id' => $payment->id,
                'balance_after' => (string) BigDecimal::of(Advances::balance($first->id, $entity->id))->plus($left)->toScale(2), 'in_books' => $inBooks,
                'created_by' => $this->tenancy->require()->userId,
            ]);
        }

        if ($inBooks) {
            // One entry a student, so that each line on a student's balance names that student.
            foreach ($ids as $id) {
                $student = $students[$id];
                $mine = $lines[$id] ?? [];
                $extra = $id === $first->id ? $advance : '0.00';
                if ($mine === [] && BigDecimal::of($extra)->isZero()) {
                    continue;
                }
                $this->postings->record(new PaymentReceived($entity, $request->receivedOn, $payment, $this->narration($payment, $student), $student,
                    $request->mode->paidInto($request->bankAccountId), $mine, $extra, count($ids) > 1 ? $student->ulid : null));
            }
        }

        return $payment->refresh();
    }

    /**
     * The dues fallen due by the day it was received, in the school's order, as far as the money goes.
     *
     * @param  Collection<int, FeeDemand>  $open
     * @return list<array{0: FeeDemand, 1: string}>
     */
    private function inOrder(Collection $open, PaymentRequest $request, BigDecimal $amount): array
    {
        $plan = [];
        $left = $amount;
        $due = $open->filter(fn (FeeDemand $d) => $d->due_on->lte($request->receivedOn));
        foreach (Allocation::order($due, FeeSettings::current()->allocation_order) as $demand) {
            $take = BigDecimal::min($left, BigDecimal::of($demand->outstanding()));
            if ($take->isPositive()) {
                $plan[] = [$demand, (string) $take->toScale(2)];
                $left = $left->minus($take);
            }
        }

        return $plan;
    }

    /**
     * The dues the person taking the money chose: each one of these students' open dues with the
     * entity, no more than is left on it, all together no more than was paid.
     *
     * @param  Collection<int, FeeDemand>  $open
     * @param  list<array{due: string, amount: string}>  $chosen
     * @return list<array{0: FeeDemand, 1: string}>
     */
    private function chosen(Collection $open, array $chosen, BigDecimal $amount): array
    {
        $plan = [];
        $total = BigDecimal::zero();
        foreach ($chosen as $i => $pick) {
            $demand = $open->firstWhere('ulid', $pick['due']);
            if ($demand === null || array_key_exists($demand->id, $plan)) {
                throw ValidationException::withMessages(["allocate.{$i}.due" => __('fees.payment_due_wrong')]);
            }
            $take = $this->money($pick['amount'], "allocate.{$i}.amount");
            if ($take->isGreaterThan($demand->outstanding())) {
                throw ValidationException::withMessages(["allocate.{$i}.amount" => __('fees.payment_more_than_left', ['amount' => $demand->outstanding()])]);
            }
            $plan[$demand->id] = [$demand, (string) $take->toScale(2)];
            $total = $total->plus($take);
        }
        if ($total->isGreaterThan($amount)) {
            throw ValidationException::withMessages(['allocate' => __('fees.payment_more_than_paid')]);
        }

        return array_values($plan);
    }

    /** What can be checked before anything is held: the amount, the day, where the money went, who paid. */
    private function check(PaymentRequest $request): BigDecimal
    {
        $amount = $this->money($request->amount, 'amount');
        $entity = $request->entity;
        if ($entity->accounting_basis === null) {
            throw ValidationException::withMessages(['entity' => __('fees.payment_no_basis', ['entity' => $entity->name])]);
        }
        if ($request->receivedOn->gt(FeeDay::today())) {
            throw ValidationException::withMessages(['received_on' => __('fees.payment_received_later')]);
        }
        if ($request->mode->intoBank() && ($request->bankAccountId === null
            || ! BankAccount::query()->whereKey($request->bankAccountId)->where('legal_entity_id', $entity->id)->exists())) {
            throw ValidationException::withMessages(['bank_account' => __('fees.payment_bank_account', ['entity' => $entity->name])]);
        }
        if ($request->reference === null && $request->mode->value !== 'cash') {
            throw ValidationException::withMessages(['reference' => __('fees.payment_reference_needed')]);
        }
        $dated = $request->cheque?->chequeDate;
        if ($dated !== null && $request->mode->isCheque()
            && ($dated->gt($request->receivedOn->addDays(90)) || $dated->lt($request->receivedOn->subMonthsNoOverflow(3)))) {
            throw ValidationException::withMessages(['cheque_date' => __('fees.cheque_date_window')]);
        }
        $ids = array_map(fn (Student $s) => $s->id, $request->students);
        if ($ids === [] || count(array_unique($ids)) !== count($ids)) {
            throw ValidationException::withMessages(['students' => __('fees.payment_students')]);
        }
        if (count($ids) > 1 && $request->payer === null) {
            throw ValidationException::withMessages(['payer' => __('fees.payment_family_payer')]);
        }
        if ($request->payer !== null && GuardianLink::query()->active()->where('guardian_id', $request->payer->id)->whereIn('student_id', $ids)->distinct()->count('student_id') !== count($ids)) {
            throw ValidationException::withMessages(['payer' => __('fees.payment_family_payer')]);
        }

        return $amount;
    }

    /** The payment already recorded with this key, if it is the same money; otherwise the key was reused. */
    private function same(Payment $payment, PaymentRequest $request): Payment
    {
        $same = $payment->legal_entity_id === $request->entity->id && $payment->student_id === $request->students[0]->id
            && $payment->mode === $request->mode && BigDecimal::of($payment->amount)->isEqualTo($this->money($request->amount, 'amount'));
        if (! $same) {
            throw ValidationException::withMessages(['idempotency_key' => __('fees.payment_key_reused')]);
        }

        return $payment;
    }

    private function money(string $value, string $field): BigDecimal
    {
        try {
            $amount = BigDecimal::of($value);
        } catch (MathException) {
            throw ValidationException::withMessages([$field => __('fees.payment_amount_invalid')]);
        }
        if (! $amount->isPositive() || $amount->getScale() > 2 || $amount->isGreaterThan('999999999999.99')) {
            throw ValidationException::withMessages([$field => __('fees.payment_amount_invalid')]);
        }

        return $amount;
    }

    private function narration(Payment $payment, Student $student): string
    {
        return __('fees.payment_narration', [
            'student' => $student->full_name, 'admission_no' => (string) $student->admission_no,
            'mode' => __("fees.payment_modes.{$payment->mode->value}"), 'reference' => $payment->reference_no === null ? '' : " {$payment->reference_no}",
        ]);
    }
}
