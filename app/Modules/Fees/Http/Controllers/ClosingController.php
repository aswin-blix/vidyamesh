<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Counter\CashDeposits;
use App\Modules\Fees\Counter\Counter;
use App\Modules\Fees\Http\Requests\RecordCashDepositRequest;
use App\Modules\Fees\Models\CashDeposit;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Identity\Store\UserDirectory;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Day-end closing (decision 123): counter sessions still open, and those closed between two
 * days, with what each should have held and what was counted; the cash each legal entity has in
 * hand; and the cash deposits. Those who see every receipt see every session and the deposits
 * (`fees.closing.view`); a person who takes fees sees their own sessions (scope "ses").
 * Recording a deposit is `fees.cash.deposit`.
 */
class ClosingController
{
    public function index(Request $request, UserDirectory $users): JsonResponse
    {
        $all = (bool) $request->user()?->can('fees.closing.view');
        abort_unless($all || $request->user()?->can('fees.payment.collect'), 403);
        $input = $request->validate(['status' => ['nullable', Rule::in(['open', 'closed'])], 'from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d']]);
        $status = $input['status'] ?? 'closed';
        $today = FeeDay::today();
        $from = CarbonImmutable::parse($input['from'] ?? $today->subDays(6)->toDateString(), 'Asia/Kolkata')->startOfDay();
        $to = CarbonImmutable::parse($input['to'] ?? $today->toDateString(), 'Asia/Kolkata')->startOfDay();
        if ($to->lt($from) || $from->diffInDays($to) > 92) {
            throw ValidationException::withMessages(['to' => __('fees.counter.range_too_long')]);
        }

        $query = CashierSession::query()->where('status', $status)
            ->when(! $all, fn ($q) => $q->where('cashier_user_id', (int) $request->user()?->getAuthIdentifier()));
        if ($status === 'closed') {
            $query->where('closed_at', '>=', $from->utc())->where('closed_at', '<', $to->addDay()->utc());
        }
        $sessions = $query->orderByDesc('opened_at')->limit(500)->get();
        $names = $users->names(array_values(array_unique($sessions->pluck('cashier_user_id')->all())));
        $deposit = (bool) $request->user()?->can('fees.cash.deposit');

        $meta = ['status' => $status, 'from' => $from->toDateString(), 'to' => $to->toDateString(), 'all' => $all, 'deposit' => $deposit, 'today' => $today->toDateString()];
        if ($all) {
            $hand = CashDeposits::inHand();
            $deposits = CashDeposit::query()->with(['legalEntity', 'bankAccount', 'slip'])
                ->whereBetween('deposited_on', [$from->toDateString(), $to->toDateString()])->orderByDesc('deposited_on')->orderByDesc('id')->limit(500)->get();
            $depositors = $users->names(array_values(array_unique($deposits->pluck('deposited_by')->all())));
            $entities = LegalEntity::query()->whereIn('id', array_keys($hand))->orderBy('name')->get();
            $banks = $deposit ? BankAccount::query()->whereIn('legal_entity_id', $entities->pluck('id'))->orderBy('bank_name')->get()->groupBy('legal_entity_id') : collect();
            $meta += [
                'in_hand' => $entities->map(fn (LegalEntity $e) => [
                    'entity' => ['id' => $e->ulid, 'name' => $e->name],
                    'amount' => $hand[$e->id],
                    'bank_accounts' => $banks->get($e->id, collect())->map(fn (BankAccount $b) => ['id' => $b->ulid, 'label' => "{$b->bank_name} {$b->maskedNumber()}"])->values()->all(),
                ])->values()->all(),
                'deposits' => $deposits->map(fn (CashDeposit $d) => self::depositRow($d) + ['deposited_by' => $depositors[$d->deposited_by] ?? null])->all(),
            ];
        }

        return response()->json([
            'data' => $sessions->map(fn (CashierSession $s) => self::session($s) + ['cashier' => $names[$s->cashier_user_id] ?? null])->values()->all(),
            'meta' => $meta,
        ]);
    }

    public function deposit(RecordCashDepositRequest $request, CashDeposits $deposits): JsonResponse
    {
        $input = $request->validated();
        $bank = BankAccount::query()->where('ulid', $input['bank_account'])->first() ?? throw ValidationException::withMessages(['bank_account' => __('fees.cash.bank_unknown')]);
        $slip = null;
        if (! empty($input['slip'])) {
            $slip = StoredFile::query()->where('ulid', $input['slip'])->first() ?? throw ValidationException::withMessages(['slip' => __('fees.cash.slip_invalid')]);
        }
        $deposit = $deposits->record($bank, CarbonImmutable::parse($input['date']), $input['amount'], $input['slip_no'], $slip, $input['remarks'] ?? null);

        return response()->json(['data' => self::depositRow($deposit->load(['legalEntity', 'bankAccount', 'slip']))], 201);
    }

    /** @return array<string, mixed> */
    public static function session(CashierSession $s): array
    {
        $open = $s->status === CashierSession::OPEN;
        $summary = $open ? Counter::summary($s) : ['totals' => $s->closing_totals ?? [], 'expected_cash' => (string) $s->expected_cash];

        return [
            'id' => $s->ulid,
            'status' => $s->status,
            'opened_at' => $s->opened_at->toIso8601String(),
            'closed_at' => $s->closed_at?->toIso8601String(),
            'opening_cash' => (string) $s->opening_cash,
            'expected_cash' => $summary['expected_cash'],
            'totals' => (object) $summary['totals'],
            'counted_cash' => $open ? null : (string) $s->counted_cash,
            'difference' => $open ? null : (string) BigDecimal::of((string) $s->counted_cash)->minus((string) $s->expected_cash)->toScale(2),
            'difference_reason' => $s->difference_reason,
            'denominations' => (object) ($s->denominations ?? []),
        ];
    }

    /** @return array<string, mixed> */
    private static function depositRow(CashDeposit $d): array
    {
        return [
            'id' => $d->ulid,
            'entity' => ['id' => $d->legalEntity->ulid, 'name' => $d->legalEntity->name],
            'bank_account' => "{$d->bankAccount->bank_name} {$d->bankAccount->maskedNumber()}",
            'deposited_on' => $d->deposited_on->toDateString(),
            'amount' => (string) $d->amount,
            'slip_no' => $d->slip_no,
            'slip_file' => $d->slip?->ulid,
            'remarks' => $d->remarks,
        ];
    }
}
