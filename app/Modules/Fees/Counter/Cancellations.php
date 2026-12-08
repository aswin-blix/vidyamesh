<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Books\Contracts\Posting\PaymentReceived;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Demands\Demands;
use App\Modules\Fees\Enums\AdvanceEntryKind;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\PaymentReversal;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Models\ReceiptCancellation;
use App\Modules\Fees\Models\StudentAdvanceEntry;
use App\Modules\Fees\Payments\Advances;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\Students\Models\Student;
use App\Platform\Approvals\Approvals;
use App\Platform\Documents\Documents;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling a receipt (decision 121; document 10, Section 3.6): asked with a reason, approved by
 * the Accountant (workflow `fees.receipt_cancellation`), and only then is the payment taken back,
 * in one transaction holding the students' rows: each allocation reversed by a row of the
 * opposite sign, the dues' paid amounts and statuses following; what it left as advance taken
 * back; its journal entries reversed on the day; the receipt and its document cancelled with the
 * reason. The number is never used again.
 */
final class Cancellations
{
    public function __construct(
        private readonly Approvals $approvals,
        private readonly Demands $demands,
        private readonly Postings $postings,
        private readonly Documents $documents,
        private readonly Tenancy $tenancy,
    ) {}

    public function ask(Receipt $receipt, string $reason, int $userId): ReceiptCancellation
    {
        $this->check($receipt);
        if (ReceiptCancellation::query()->where('receipt_id', $receipt->id)->where('status', ReceiptCancellation::WAITING)->exists()) {
            throw ValidationException::withMessages(['reason' => __('fees.receipt_cancel.already_waiting')]);
        }

        return DB::transaction(function () use ($receipt, $reason, $userId) {
            $cancellation = ReceiptCancellation::query()->create(['receipt_id' => $receipt->id, 'reason' => trim($reason), 'requested_by' => $userId]);
            $payment = $receipt->payment;
            $this->approvals->request(
                FeesServiceProvider::RECEIPT_CANCELLATION_WORKFLOW,
                $cancellation,
                __('fees.receipt_cancel.title', ['number' => $receipt->receipt_no, 'student' => $receipt->student->full_name]),
                ['receipt' => $receipt->receipt_no, 'student' => $receipt->student->full_name, 'admission_no' => $receipt->student->admission_no,
                    'received_on' => $payment->received_on->format('d/m/Y'), 'mode' => __("fees.payment_modes.{$payment->mode->value}"),
                    'amount' => "₹{$receipt->amount}", 'reason' => $cancellation->reason],
                (string) $receipt->amount,
            );

            return $cancellation->refresh();
        });
    }

    /** Done when the request is approved: the payment taken back and the receipt cancelled. */
    public function cancel(ReceiptCancellation $cancellation): void
    {
        DB::transaction(function () use ($cancellation) {
            $receipt = Receipt::query()->with(['payment', 'document'])->lockForUpdate()->findOrFail($cancellation->receipt_id);
            $payment = $receipt->payment;
            $allocations = PaymentAllocation::query()->where('payment_id', $payment->id)->whereNull('reverses_allocation_id')->orderBy('id')->get();
            $ids = $allocations->pluck('student_id')->push($payment->student_id)->unique()->sort()->values();
            $students = Student::query()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $this->check($receipt);

            $today = FeeDay::today();
            $userId = (int) $this->tenancy->require()->userId;
            PaymentReversal::query()->create([
                'payment_id' => $payment->id, 'receipt_cancellation_id' => $cancellation->id, 'reversed_on' => $today->toDateString(), 'created_by' => $userId,
            ]);
            $dues = FeeDemand::query()->whereIn('id', $allocations->pluck('fee_demand_id'))->with('adjustments')->lockForUpdate()->get()->keyBy('id');
            foreach ($allocations as $a) {
                PaymentAllocation::query()->create([
                    'payment_id' => $payment->id, 'fee_demand_id' => $a->fee_demand_id, 'student_id' => $a->student_id,
                    'amount' => (string) BigDecimal::of($a->amount)->negated()->toScale(2), 'before_accrual' => $a->before_accrual, 'reverses_allocation_id' => $a->id,
                ]);
                $this->demands->settle($dues[$a->fee_demand_id], (string) BigDecimal::of($a->amount)->negated()->toScale(2));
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
                    $this->reverseEntry($payment, $students[$id], __('fees.receipt_cancel.narration', ['number' => $receipt->receipt_no, 'reason' => $cancellation->reason]));
                }
            }

            $receipt->forceFill(['status' => Receipt::CANCELLED])->save();
            $this->documents->cancel($receipt->document, $cancellation->reason);
            $this->decide($cancellation, ReceiptCancellation::APPROVED);
        });
    }

    public function decide(ReceiptCancellation $cancellation, string $status): void
    {
        if ($cancellation->status === ReceiptCancellation::WAITING) {
            $cancellation->forceFill(['status' => $status, 'decided_at' => now()])->save();
        }
    }

    /**
     * What makes a receipt impossible to cancel now: already cancelled; the advance it left used
     * since; or money it paid on a due before the due fell into the books, which has since happened
     * (taking it back would need the accrual moved, so the Accountant does it by hand).
     */
    private function check(Receipt $receipt): void
    {
        $payment = $receipt->payment;
        if ($receipt->status !== Receipt::ISSUED || PaymentReversal::query()->where('payment_id', $payment->id)->exists()) {
            throw ValidationException::withMessages(['reason' => __('fees.receipt_cancel.already_cancelled')]);
        }
        $credit = StudentAdvanceEntry::query()->where('payment_id', $payment->id)->where('kind', AdvanceEntryKind::Credit->value)->first();
        if ($credit !== null && BigDecimal::of(Advances::balance($credit->student_id, $credit->legal_entity_id))->isLessThan($credit->amount)) {
            throw ValidationException::withMessages(['reason' => __('fees.receipt_cancel.advance_used', ['amount' => DocumentFilters::inr((string) $credit->amount)])]);
        }
        if ($payment->in_books && PaymentAllocation::query()->where('payment_id', $payment->id)->where('before_accrual', true)
            ->whereHas('demand', fn ($q) => $q->whereNotNull('accrual_entry_id'))->exists()) {
            throw ValidationException::withMessages(['reason' => __('fees.receipt_cancel.accrued_since')]);
        }
    }

    /** The payment's entry for this student reversed: a family's entries name the student, a single payment's does not. */
    private function reverseEntry(Payment $payment, Student $student, string $narration): void
    {
        $today = FeeDay::today();
        foreach ([$student->ulid, null] as $occasion) {
            $event = new PaymentReceived($payment->legalEntity, $payment->received_on, $payment, $narration, $student,
                $payment->mode->paidInto($payment->bank_account_id), [], '0.00', $occasion);
            if ($this->postings->reverse($event, $today, $narration) !== null) {
                return;
            }
        }
    }
}
