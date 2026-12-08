<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Books\Contracts\Posting\ChequeCleared;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Contracts\Charge;
use App\Modules\Fees\Contracts\Charges;
use App\Modules\Fees\Enums\DemandStatus;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\FeeDemand;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Models\ReceiptCancellation;
use App\Modules\Fees\Payments\Reversals;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Platform\Documents\Documents;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Messaging\Messaging;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The cheque register (decision 122; document 10, Sections 5 and 9): cheques and demand drafts
 * taken at the counter are deposited into a bank account of their entity, then cleared or
 * bounced, as the bank statement shows. Clearing moves the money from Cheques in Hand to the
 * bank. A bounce takes the payment back (`Reversals`), cancels its receipt, charges the school's
 * bounce charge through the charge posting API, and tells the family.
 */
final class Cheques
{
    public function __construct(
        private readonly Reversals $reversals,
        private readonly Postings $postings,
        private readonly Charges $charges,
        private readonly Documents $documents,
        private readonly Receipts $receipts,
        private readonly Messaging $messaging,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Deposits cheques in hand into one bank account on a day: each of the account's entity, dated
     * that day or before, and received by then.
     *
     * @param  Collection<int, Cheque>  $cheques
     */
    public function deposit(Collection $cheques, BankAccount $bank, CarbonImmutable $on): int
    {
        $this->notLater($on);

        return DB::transaction(function () use ($cheques, $bank, $on) {
            $held = Cheque::query()->with('payment')->whereIn('id', $cheques->pluck('id'))->orderBy('id')->lockForUpdate()->get();
            foreach ($held as $cheque) {
                $payment = $cheque->payment;
                $number = $payment->reference_no;
                $refusal = match (true) {
                    $cheque->status !== Cheque::RECEIVED => __('fees.cheque.not_in_hand', ['number' => $number]),
                    $payment->legal_entity_id !== $bank->legal_entity_id => __('fees.cheque.other_entity', ['number' => $number]),
                    $cheque->cheque_date->gt($on) => __('fees.cheque.dated_later', ['number' => $number, 'date' => $cheque->cheque_date->format('d/m/Y')]),
                    $payment->received_on->gt($on) => __('fees.cheque.before_received', ['number' => $number]),
                    ReceiptCancellation::query()->where('status', ReceiptCancellation::WAITING)->whereHas('receipt', fn ($q) => $q->where('payment_id', $payment->id))->exists() => __('fees.cheque.cancel_waiting', ['number' => $number]),
                    default => null,
                };
                if ($refusal !== null) {
                    throw ValidationException::withMessages(['cheques' => $refusal]);
                }
                $cheque->forceFill(['status' => Cheque::DEPOSITED, 'deposited_on' => $on->toDateString(), 'deposit_bank_account_id' => $bank->id, 'deposited_by' => $this->userId()])->save();
            }

            return $held->count();
        });
    }

    /** The bank has paid the cheque: in the books, the money moves from Cheques in Hand to the bank account. */
    public function clear(Cheque $cheque, CarbonImmutable $on): Cheque
    {
        $this->notLater($on);

        return DB::transaction(function () use ($cheque, $on) {
            $cheque = $this->deposited($cheque, $on);
            $payment = $cheque->payment;
            $cheque->forceFill(['status' => Cheque::CLEARED, 'cleared_on' => $on->toDateString(), 'settled_by' => $this->userId()])->save();
            if ($payment->in_books) {
                $this->postings->record(new ChequeCleared($payment->legalEntity, $on, $cheque, __('fees.cheque.cleared_narration', ['number' => $payment->reference_no]),
                    (int) $cheque->deposit_bank_account_id, (string) $payment->amount));
            }

            return $cheque;
        });
    }

    /**
     * The bank has returned the cheque unpaid: the payment is taken back on that day, its receipt
     * cancelled, and the bounce charge (the school's, or `$charge`; "0" for none) raised on the
     * student it was for. The family is told once it is recorded.
     */
    public function bounce(Cheque $cheque, CarbonImmutable $on, string $reason, ?string $charge = null): Cheque
    {
        $this->notLater($on);
        $settings = FeeSettings::current();
        $amount = $charge === null ? $settings->bounce_charge : (BigDecimal::of($charge)->isZero() ? null : $charge);
        if ($amount !== null && $settings->bounceHead === null) {
            throw ValidationException::withMessages(['charge' => __('fees.cheque.no_bounce_head')]);
        }

        $cheque = DB::transaction(function () use ($cheque, $on, $reason, $amount, $settings) {
            $cheque = $this->deposited($cheque, $on);
            $payment = $cheque->payment;
            $receipt = Receipt::query()->with('document')->where('payment_id', $payment->id)->lockForUpdate()->first();
            $words = __('fees.cheque.bounced_reason', ['number' => $payment->reference_no, 'reason' => $reason]);
            $this->reversals->reverse($payment, $on, $words, 'fees.cheque', cheque: $cheque);
            if ($receipt !== null && $receipt->status === Receipt::ISSUED) {
                $receipt->forceFill(['status' => Receipt::CANCELLED])->save();
                $this->documents->cancel($receipt->document, $words);
            }
            $demandId = null;
            if ($amount !== null && $settings->bounceHead !== null) {
                $ulid = $this->charges->charge(new Charge($payment->student, $settings->bounceHead->ulid, (string) $amount,
                    __('fees.cheque.charge_label', ['number' => $payment->reference_no]), $on, $cheque, $on));
                $demandId = FeeDemand::query()->where('ulid', $ulid)->value('id');
            }
            $cheque->forceFill([
                'status' => Cheque::BOUNCED, 'bounced_on' => $on->toDateString(), 'bounce_reason' => $reason,
                'bounce_charge_demand_id' => $demandId, 'settled_by' => $this->userId(),
            ])->save();

            return $cheque;
        });
        $this->tell($cheque, $on, $reason);

        return $cheque;
    }

    /** The family hears that the cheque came back, and what is now to be paid. */
    private function tell(Cheque $cheque, CarbonImmutable $on, string $reason): int
    {
        $payment = $cheque->payment->load(['legalEntity', 'payer', 'student']);
        $recipients = $this->receipts->recipients($payment);
        if ($recipients === []) {
            return 0;
        }
        $students = $payment->allocations()->pluck('student_id')->push($payment->student_id)->unique()->all();
        $due = FeeDemand::query()->whereIn('student_id', $students)->where('legal_entity_id', $payment->legal_entity_id)
            ->whereIn('status', [DemandStatus::Open->value, DemandStatus::PartPaid->value])->where('due_on', '<=', FeeDay::today()->toDateString())->get()
            ->reduce(fn (BigDecimal $sum, FeeDemand $d) => $sum->plus($d->outstanding()), BigDecimal::zero());
        $this->messaging->to($recipients)->about($cheque)->template(FeesServiceProvider::CHEQUE_BOUNCED_MESSAGE, [
            'name' => $payment->payer !== null ? $payment->payer->full_name : $payment->student->full_name,
            'amount' => DocumentFilters::inr((string) $payment->amount),
            'number' => (string) $payment->reference_no,
            'date' => $on->format('d/m/Y'),
            'reason' => $reason,
            'due' => DocumentFilters::inr((string) $due->toScale(2)),
            'entity' => $payment->legalEntity->name,
        ])->send();

        return count($recipients);
    }

    /** The cheque, held, if it is in the bank and the day is not before it went in. */
    private function deposited(Cheque $cheque, CarbonImmutable $on): Cheque
    {
        $held = Cheque::query()->with(['payment.legalEntity', 'payment.student'])->lockForUpdate()->findOrFail($cheque->id);
        if ($held->status !== Cheque::DEPOSITED) {
            throw ValidationException::withMessages(['cheque' => __('fees.cheque.not_deposited')]);
        }
        if ($held->deposited_on !== null && $on->lt($held->deposited_on)) {
            throw ValidationException::withMessages(['date' => __('fees.cheque.before_deposit', ['date' => $held->deposited_on->format('d/m/Y')])]);
        }

        return $held;
    }

    private function notLater(CarbonImmutable $on): void
    {
        if ($on->gt(FeeDay::today())) {
            throw ValidationException::withMessages(['date' => __('fees.cheque.date_later')]);
        }
    }

    private function userId(): int
    {
        return (int) $this->tenancy->require()->userId;
    }
}
