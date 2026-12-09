<?php

namespace App\Modules\Fees\Counter;

use App\Modules\Books\Contracts\Posting\CashDeposited;
use App\Modules\Books\Contracts\Postings;
use App\Modules\Fees\Enums\PaymentMode;
use App\Modules\Fees\FeesServiceProvider;
use App\Modules\Fees\Models\CashDeposit;
use App\Modules\Fees\Models\CashierSession;
use App\Modules\Fees\Models\Payment;
use App\Modules\Fees\Support\BooksStart;
use App\Modules\Fees\Support\FeeDay;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Platform\Documents\Rendering\DocumentFilters;
use App\Platform\Files\FileStorage;
use App\Platform\Files\Models\StoredFile;
use App\Platform\Tenancy\Tenancy;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Counter cash taken to the bank (decision 123; document 10, Section 10). The cash a legal entity
 * has in hand is the cash paid to it at the counter in sessions already closed (and cash paid
 * outside a session), whose receipts still stand, less what was deposited. A deposit goes into
 * one of the entity's bank accounts, never for more than is in hand, with the bank's slip
 * number and, if taken, a photo of the slip; it posts Bank against Cash in Hand.
 */
final class CashDeposits
{
    public function __construct(
        private readonly Postings $postings,
        private readonly FileStorage $files,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Cash in hand of each legal entity that has any, by entity ID.
     *
     * @return array<int, string>
     */
    public static function inHand(?int $entityId = null): array
    {
        $paid = Payment::query()->where('mode', PaymentMode::Cash->value)->doesntHave('reversal')
            ->where(fn ($q) => $q->whereNull('cashier_session_id')->orWhereHas('cashierSession', fn ($s) => $s->where('status', CashierSession::CLOSED)))
            ->when($entityId !== null, fn ($q) => $q->where('legal_entity_id', $entityId))
            ->get(['legal_entity_id', 'amount'])->groupBy('legal_entity_id');
        $deposited = CashDeposit::query()->when($entityId !== null, fn ($q) => $q->where('legal_entity_id', $entityId))
            ->get(['legal_entity_id', 'amount'])->groupBy('legal_entity_id');
        $sum = fn ($rows) => $rows->reduce(fn (BigDecimal $s, $r) => $s->plus((string) $r->amount), BigDecimal::zero());
        $hand = [];
        foreach ($paid->keys()->merge($deposited->keys())->unique() as $id) {
            $left = $sum($paid->get($id, collect()))->minus($sum($deposited->get($id, collect())));
            if (! $left->isZero()) {
                $hand[(int) $id] = (string) $left->toScale(2);
            }
        }

        return $hand;
    }

    public function record(BankAccount $bank, CarbonImmutable $on, string $amount, string $slipNo, ?StoredFile $slip = null, ?string $remarks = null): CashDeposit
    {
        if ($on->gt(FeeDay::today())) {
            throw ValidationException::withMessages(['date' => __('fees.cash.date_later')]);
        }
        $userId = (int) $this->tenancy->require()->userId;
        if ($slip !== null && ($slip->category !== FeesServiceProvider::DEPOSIT_SLIP_FILES || ! $slip->isUploaded() || $slip->uploaded_by !== $userId || $slip->owner_type !== null)) {
            throw ValidationException::withMessages(['slip' => __('fees.cash.slip_invalid')]);
        }
        $bank->loadMissing('legalEntity');
        $entity = $bank->legalEntity;

        return DB::transaction(function () use ($bank, $entity, $on, $amount, $slipNo, $slip, $remarks, $userId) {
            // Deposits of one entity wait for each other, so two never take the same cash.
            BankAccount::query()->where('legal_entity_id', $entity->id)->orderBy('id')->lockForUpdate()->get();
            $hand = BigDecimal::of(self::inHand($entity->id)[$entity->id] ?? '0');
            if (BigDecimal::of($amount)->isGreaterThan($hand)) {
                throw ValidationException::withMessages(['amount' => __('fees.cash.more_than_in_hand', ['amount' => DocumentFilters::inr((string) $hand->toScale(2))])]);
            }
            $start = BooksStart::of($entity);
            $deposit = CashDeposit::query()->create([
                'legal_entity_id' => $entity->id, 'bank_account_id' => $bank->id, 'deposited_on' => $on->toDateString(),
                'amount' => (string) BigDecimal::of($amount)->toScale(2), 'slip_no' => trim($slipNo), 'slip_file_id' => $slip?->id,
                'remarks' => trim((string) $remarks) ?: null, 'in_books' => $start !== null && $on->gte($start), 'deposited_by' => $userId,
            ]);
            if ($slip !== null) {
                $this->files->attach($slip, $deposit);
            }
            if ($deposit->in_books) {
                $this->postings->record(new CashDeposited($entity, $on, $deposit, __('fees.cash.narration', ['slip' => $deposit->slip_no, 'bank' => $bank->bank_name]),
                    $bank->id, (string) $deposit->amount));
            }

            return $deposit;
        });
    }
}
