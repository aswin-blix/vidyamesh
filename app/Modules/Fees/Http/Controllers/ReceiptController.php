<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Counter\Cancellations;
use App\Modules\Fees\Counter\Receipts;
use App\Modules\Fees\Models\PaymentAllocation;
use App\Modules\Fees\Models\Receipt;
use App\Modules\Fees\Support\FeeDay;
use App\Platform\Documents\Documents;
use App\Platform\Identity\Store\UserDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Receipts (decision 120): the receipts issued between two days, and each one's PDF. The
 * Accountant, the Principal and the Auditor see every receipt (`fees.receipt.view`); a person who
 * takes fees sees those taken in their own counter sessions (document 08, scope "ses").
 */
class ReceiptController
{
    public function index(Request $request, UserDirectory $users): JsonResponse
    {
        $today = FeeDay::today();
        try {
            $from = CarbonImmutable::parse((string) ($request->query('from') ?: $today->toDateString()));
            $to = CarbonImmutable::parse((string) ($request->query('to') ?: $today->toDateString()));
        } catch (\Throwable) {
            throw ValidationException::withMessages(['from' => __('validation.date', ['attribute' => 'from'])]);
        }
        if ($to->lt($from) || $from->diffInDays($to) > 92) {
            throw ValidationException::withMessages(['to' => __('fees.counter.range_too_long')]);
        }
        $all = (bool) $request->user()?->can('fees.receipt.view');
        $receipts = $this->visible($request, $all)->with(['payment.legalEntity', 'payment.allocations.demand.student', 'student', 'cancellations'])
            ->whereHas('payment', fn ($q) => $q->whereBetween('received_on', [$from->toDateString(), $to->toDateString()]))
            ->orderByDesc('id')->limit(1000)->get();
        $names = $users->names(array_values(array_unique(array_filter($receipts->map(fn (Receipt $r) => $r->payment->collected_by)->all()))));

        return response()->json([
            'data' => $receipts->map(fn (Receipt $r) => [...self::receipt($r), 'collected_by' => $names[$r->payment->collected_by] ?? null])->values()->all(),
            'meta' => ['from' => $from->toDateString(), 'to' => $to->toDateString(), 'all' => $all],
        ]);
    }

    public function pdf(Request $request, string $receipt, Documents $documents): Response
    {
        $model = $this->visible($request, (bool) $request->user()?->can('fees.receipt.view'))->with('document')->where('ulid', $receipt)->firstOrFail();
        $name = rawurlencode('receipt-'.str_replace('/', '-', $model->receipt_no).'.pdf');

        return response($documents->pdf($model->document), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename*=UTF-8''{$name}",
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Asks to cancel a receipt, with the reason; the Accountant approves (decision 121). */
    public function cancel(Request $request, string $receipt, Cancellations $cancellations): JsonResponse
    {
        $reason = trim((string) $request->validate(['reason' => ['required', 'string', 'min:5', 'max:300']])['reason']);
        $model = $this->visible($request, (bool) $request->user()?->can('fees.receipt.view'))->with(['payment', 'student'])->where('ulid', $receipt)->firstOrFail();
        $cancellations->ask($model, $reason, (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => self::receipt($model->refresh()->load(['payment.legalEntity', 'payment.allocations.demand.student', 'student', 'cancellations']))]);
    }

    /** Sends the receipt to the family again. */
    public function send(Request $request, string $receipt, Receipts $receipts): JsonResponse
    {
        $model = $this->visible($request, (bool) $request->user()?->can('fees.receipt.view'))->where('ulid', $receipt)->firstOrFail();
        if ($model->status !== Receipt::ISSUED) {
            throw ValidationException::withMessages(['receipt' => __('fees.receipt_cancel.already_cancelled')]);
        }
        $count = $receipts->send($model);
        if ($count === 0) {
            throw ValidationException::withMessages(['receipt' => __('fees.receipt_send.nobody')]);
        }

        return response()->json(['data' => ['sent_to' => $count]]);
    }

    /** @return array<string, mixed> */
    public static function receipt(Receipt $r): array
    {
        $payment = $r->payment;

        return [
            'id' => $r->ulid,
            'receipt_no' => $r->receipt_no,
            'financial_year' => $r->financial_year,
            'status' => $r->status,
            'amount' => (string) $r->amount,
            'received_on' => $payment->received_on->toDateString(),
            'mode' => $payment->mode->value,
            'reference' => $payment->reference_no,
            'entity' => $payment->legalEntity->name,
            'student' => ['id' => $r->student->ulid, 'name' => $r->student->full_name, 'admission_no' => $r->student->admission_no],
            'students' => $payment->allocations->toBase()->map(fn (PaymentAllocation $a) => $a->demand->student->full_name)->push($r->student->full_name)->unique()->values()->all(),
            'issued_at' => $r->issued_at->toIso8601String(),
            'cancellation' => ($c = $r->cancellations->sortByDesc('id')->first()) === null ? null : ['status' => $c->status, 'reason' => $c->reason],
        ];
    }

    /** @return Builder<Receipt> */
    private function visible(Request $request, bool $all)
    {
        abort_unless($all || $request->user()?->can('fees.payment.collect'), 403);
        $query = Receipt::query();
        if (! $all) {
            $user = (int) $request->user()?->getAuthIdentifier();
            $query->whereHas('payment.cashierSession', fn ($q) => $q->where('cashier_user_id', $user));
        }

        return $query;
    }
}
