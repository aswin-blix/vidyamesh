<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Counter\Cheques;
use App\Modules\Fees\Http\Requests\DepositChequesRequest;
use App\Modules\Fees\Http\Requests\SettleChequeRequest;
use App\Modules\Fees\Models\Cheque;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Identity\Store\UserDirectory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Cheques (decision 122): the cheque register. Cheques in hand and in the bank are always
 * listed; cleared, bounced and returned ones between two days. Those who see every receipt see
 * every cheque (`fees.cheque.view`); a person who takes fees sees the cheques of their own counter
 * sessions (scope "ses"). Depositing, clearing and bouncing are `fees.cheque.manage`.
 */
class ChequeController
{
    public const SHOWN = ['open', 'cleared', 'bounced', 'returned'];

    public function index(Request $request, UserDirectory $users): JsonResponse
    {
        $input = $request->validate(['status' => ['nullable', Rule::in(self::SHOWN)], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $status = $input['status'] ?? 'open';
        $today = FeeDay::today();
        $query = $this->visible($request)->with(['payment.legalEntity', 'payment.student', 'payment.receipt', 'depositAccount', 'bounceCharge']);
        $meta = ['status' => $status];
        if ($status === 'open') {
            $query->whereIn('status', [Cheque::RECEIVED, Cheque::DEPOSITED]);
        } else {
            $from = CarbonImmutable::parse($input['from'] ?? $today->subDays(30)->toDateString());
            $to = CarbonImmutable::parse($input['to'] ?? $today->toDateString());
            if ($to->lt($from) || $from->diffInDays($to) > 92) {
                throw ValidationException::withMessages(['to' => __('fees.counter.range_too_long')]);
            }
            $column = ['cleared' => 'cleared_on', 'bounced' => 'bounced_on', 'returned' => 'updated_at'][$status];
            $query->where('status', $status)->whereBetween($column, [$from->toDateString(), $status === 'returned' ? $to->addDay()->toDateString() : $to->toDateString()]);
            $meta += ['from' => $from->toDateString(), 'to' => $to->toDateString()];
        }
        $cheques = $query->orderBy('cheque_date')->orderBy('id')->limit(1000)->get();
        $names = $users->names(array_values(array_unique(array_filter($cheques->map(fn (Cheque $c) => $c->payment->collected_by)->all()))));
        $manage = (bool) $request->user()?->can('fees.cheque.manage');
        $entities = LegalEntity::query()->whereIn('id', $cheques->map(fn (Cheque $c) => $c->payment->legal_entity_id)->unique())->pluck('ulid', 'id');

        return response()->json([
            'data' => $cheques->map(fn (Cheque $c) => [...self::cheque($c), 'collected_by' => $names[$c->payment->collected_by] ?? null])->values()->all(),
            'meta' => $meta + [
                'all' => (bool) $request->user()?->can('fees.cheque.view'),
                'manage' => $manage,
                'today' => $today->toDateString(),
                'bounce_charge' => $manage ? FeeSettings::current()->bounce_charge : null,
                'bank_accounts' => $manage ? BankAccount::query()->whereIn('legal_entity_id', $entities->keys())->orderBy('bank_name')->get()
                    ->map(fn (BankAccount $b) => ['id' => $b->ulid, 'entity' => $entities[$b->legal_entity_id], 'label' => "{$b->bank_name} {$b->maskedNumber()}"])->values()->all() : [],
            ],
        ]);
    }

    public function deposit(DepositChequesRequest $request, Cheques $cheques): JsonResponse
    {
        $ids = $request->validated('cheques');
        $found = Cheque::query()->whereIn('ulid', $ids)->get();
        $bank = BankAccount::query()->where('ulid', $request->validated('bank_account'))->first();
        if ($found->count() !== count($ids) || $bank === null) {
            throw ValidationException::withMessages(['cheques' => __('fees.cheque.not_in_hand', ['number' => ''])]);
        }
        $count = $cheques->deposit($found, $bank, CarbonImmutable::parse((string) $request->validated('date')));

        return response()->json(['data' => ['deposited' => $count]]);
    }

    public function clear(SettleChequeRequest $request, string $cheque, Cheques $cheques): JsonResponse
    {
        $model = Cheque::query()->where('ulid', $cheque)->firstOrFail();
        $cheques->clear($model, CarbonImmutable::parse((string) $request->validated('date')));

        return response()->json(['data' => self::cheque($this->fresh($model))]);
    }

    public function bounce(SettleChequeRequest $request, string $cheque, Cheques $cheques): JsonResponse
    {
        $model = Cheque::query()->where('ulid', $cheque)->firstOrFail();
        $charge = $request->validated('charge');
        $cheques->bounce($model, CarbonImmutable::parse((string) $request->validated('date')), trim((string) $request->validated('reason')),
            $charge === null || $charge === '' ? null : (string) $charge);

        return response()->json(['data' => self::cheque($this->fresh($model))]);
    }

    /** @return array<string, mixed> */
    public static function cheque(Cheque $c): array
    {
        $payment = $c->payment;

        return [
            'id' => $c->ulid,
            'number' => $payment->reference_no,
            'mode' => $payment->mode->value,
            'bank_name' => $c->bank_name,
            'cheque_date' => $c->cheque_date->toDateString(),
            'received_on' => $payment->received_on->toDateString(),
            'amount' => (string) $payment->amount,
            'entity' => ['id' => $payment->legalEntity->ulid, 'name' => $payment->legalEntity->name],
            'student' => ['id' => $payment->student->ulid, 'name' => $payment->student->full_name, 'admission_no' => $payment->student->admission_no],
            'receipt' => $payment->receipt === null ? null : ['id' => $payment->receipt->ulid, 'number' => $payment->receipt->receipt_no, 'status' => $payment->receipt->status],
            'status' => $c->status,
            'deposited_on' => $c->deposited_on?->toDateString(),
            'deposited_into' => $c->depositAccount === null ? null : "{$c->depositAccount->bank_name} {$c->depositAccount->maskedNumber()}",
            'cleared_on' => $c->cleared_on?->toDateString(),
            'bounced_on' => $c->bounced_on?->toDateString(),
            'bounce_reason' => $c->bounce_reason,
            'bounce_charge' => $c->bounceCharge === null ? null : (string) $c->bounceCharge->amount,
        ];
    }

    private function fresh(Cheque $cheque): Cheque
    {
        return Cheque::query()->with(['payment.legalEntity', 'payment.student', 'payment.receipt', 'depositAccount', 'bounceCharge'])->findOrFail($cheque->id);
    }

    /** @return Builder<Cheque> */
    private function visible(Request $request): Builder
    {
        $all = (bool) $request->user()?->can('fees.cheque.view');
        abort_unless($all || $request->user()?->can('fees.payment.collect'), 403);
        $query = Cheque::query();
        if (! $all) {
            $user = (int) $request->user()?->getAuthIdentifier();
            $query->whereHas('payment.cashierSession', fn ($q) => $q->where('cashier_user_id', $user));
        }

        return $query;
    }
}
