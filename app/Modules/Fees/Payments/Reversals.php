<?php

namespace App\Modules\Fees\Payments;

use App\Modules\Books\Contracts\Posting\PaymentReceived;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\AdvanceEntryKind;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\PaymentReversal;
use App\Modules\Fees\Models\ReceiptCancellation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Students\Models\Student;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Taking a payment back, for a cancelled receipt (decision 121) or a bounced cheque (decision
 * 122). Called inside the caller's transaction; holds the students' rows, then: a
 * `payment_reversals` row naming the cause; each allocation taken back by a row of the opposite
 * amount, the dues' paid amounts and statuses following; what it left as advance taken back by a
 * `reversal` entry; its journal entries (one a student) reversed on the day. Nothing is changed.
 */
final class Reversals
{
    public function __construct(
        private readonly Demands $demands,
        private readonly Postings $postings,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Why the payment cannot be taken back here, as a message under `$messages` (fees.receipt_cancel
     * or fees.cheque): the advance it left used since, or money it paid on a due before the due
     * fell into the books, which has happened since (the accrual would have to be moved too).
     */
    public function refusal(Payment $payment, string $messages): ?string
    {
        if (PaymentReversal::query()->where('payment_id', $payment->id)->exists()) {
            return __("{$messages}.already_cancelled");
        }
        $credit = StudentAdvanceEntry::query()->where('payment_id', $payment->id)->where('kind', AdvanceEntryKind::Credit->value)->first();
        if ($credit !== null && BigDecimal::of(Advances::balance($credit->student_id, $credit->legal_entity_id))->isLessThan($credit->amount)) {
            return __("{$messages}.advance_used", ['amount' => DocumentFilters::inr((string) $credit->amount)]);
        }
        if ($payment->in_books && PaymentAllocation::query()->where('payment_id', $payment->id)->where('before_accrual', true)
            ->whereHas('demand', fn ($q) => $q->whereNotNull('accrual_entry_id'))->exists()) {
            return __("{$messages}.accrued_since");
        }

        return null;
    }

    /** Takes the payment back on `$on`, for the cancellation or the cheque; refuses as `refusal()` does. */
    public function reverse(Payment $payment, CarbonImmutable $on, string $narration, string $messages, ?ReceiptCancellation $cancellation = null, ?Cheque $cheque = null): PaymentReversal
    {
        $allocations = PaymentAllocation::query()->where('payment_id', $payment->id)->whereNull('reverses_allocation_id')->orderBy('id')->get();
        $ids = $allocations->pluck('student_id')->push($payment->student_id)->unique()->sort()->values();
        $students = Student::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        $refusal = $this->refusal($payment, $messages);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['reason' => $refusal]);
        }

        $userId = (int) $this->tenancy->require()->userId;
        $reversal = PaymentReversal::query()->create([
            'payment_id' => $payment->id, 'receipt_cancellation_id' => $cancellation?->id, 'cheque_id' => $cheque?->id,
            'reversed_on' => $on->toDateString(), 'created_by' => $userId,
        ]);
        $dues = FeeDemand::query()->whereIn('id', $allocations->pluck('fee_demand_id'))->with('adjustments')->lockForUpdate()->get()->keyBy('id');
        foreach ($allocations as $a) {
            $back = (string) BigDecimal::of($a->amount)->negated()->toScale(2);
            PaymentAllocation::query()->create([
                'payment_id' => $payment->id, 'fee_demand_id' => $a->fee_demand_id, 'student_id' => $a->student_id,
                'amount' => $back, 'before_accrual' => $a->before_accrual, 'reverses_allocation_id' => $a->id,
            ]);
            $this->demands->settle($dues[$a->fee_demand_id], $back);
        }
        $credit = StudentAdvanceEntry::query()->where('payment_id', $payment->id)->where('kind', AdvanceEntryKind::Credit->value)->first();
        if ($credit !== null) {
            StudentAdvanceEntry::query()->create([
                'student_id' => $credit->student_id, 'legal_entity_id' => $credit->legal_entity_id, 'kind' => AdvanceEntryKind::Reversal, 'amount' => (string) $credit->amount,
                'payment_id' => $payment->id, 'in_books' => $credit->in_books, 'created_by' => $userId,
                'balance_after' => (string) BigDecimal::of(Advances::balance($credit->student_id, $credit->legal_entity_id))->minus($credit->amount)->toScale(2),
            ]);
        }
        if ($payment->in_books) {
            foreach ($ids as $id) {
                $this->reverseEntry($payment, $students[$id], $on, $narration);
            }
        }

        return $reversal;
    }

    /** The payment's entry for this student reversed: a family's entries name the student, a single payment's does not. */
    private function reverseEntry(Payment $payment, Student $student, CarbonImmutable $on, string $narration): void
    {
        foreach ([$student->ulid, null] as $occasion) {
            $event = new PaymentReceived($payment->legalEntity, $payment->received_on, $payment, $narration, $student,
                $payment->mode->paidInto($payment->bank_account_id), [], '0.00', $occasion);
            if ($this->postings->reverse($event, $on, $narration) !== null) {
                return;
            }
        }
    }
}
