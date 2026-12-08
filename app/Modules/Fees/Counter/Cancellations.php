<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Models\ReceiptCancellation;
use App\Modules\Fees\Payments\Reversals;
use App\Modules\Fees\Support\FeeDay;
use App\Platform\Approvals\Approvals;
use App\Platform\Documents\Documents;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cancelling a receipt (decision 121; document 10, Section 3.6): asked with a reason, approved by
 * the Accountant (workflow `fees.receipt_cancellation`), and only then is the payment taken back
 * (`Reversals`) and the receipt and its document cancelled with the reason, in one transaction.
 * A cheque still in hand is returned; one already deposited cannot be cancelled (decision 122).
 * The number is never used again.
 */
final class Cancellations
{
    public function __construct(
        private readonly Approvals $approvals,
        private readonly Reversals $reversals,
        private readonly Documents $documents,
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
            $receipt = Receipt::query()->with(['payment.legalEntity', 'document'])->lockForUpdate()->findOrFail($cancellation->receipt_id);
            $cheque = Cheque::query()->where('payment_id', $receipt->payment_id)->lockForUpdate()->first();
            $this->check($receipt);

            $this->reversals->reverse($receipt->payment, FeeDay::today(), __('fees.receipt_cancel.narration', ['number' => $receipt->receipt_no, 'reason' => $cancellation->reason]),
                'fees.receipt_cancel', cancellation: $cancellation);
            // A cheque still in hand goes back to the family (decision 122).
            $cheque?->forceFill(['status' => Cheque::RETURNED])->save();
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
     * What makes a receipt impossible to cancel now: already cancelled; a cheque that is no longer
     * in hand (decision 122: deposited, it clears or bounces; cleared, the money is given back as a
     * refund); or what `Reversals` refuses.
     */
    private function check(Receipt $receipt): void
    {
        $payment = $receipt->payment;
        if ($receipt->status !== Receipt::ISSUED) {
            throw ValidationException::withMessages(['reason' => __('fees.receipt_cancel.already_cancelled')]);
        }
        $cheque = Cheque::query()->where('payment_id', $payment->id)->first();
        if ($cheque !== null && $cheque->status !== Cheque::RECEIVED) {
            throw ValidationException::withMessages(['reason' => __("fees.receipt_cancel.cheque_{$cheque->status}")]);
        }
        $refusal = $this->reversals->refusal($payment, 'fees.receipt_cancel');
        if ($refusal !== null) {
            throw ValidationException::withMessages(['reason' => $refusal]);
        }
    }
}
