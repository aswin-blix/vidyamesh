<?php

namespace App\Platform\Messaging;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Models\CreditTransaction;
use App\Platform\Messaging\Models\CreditWallet;
use App\Platform\Tenancy\Support\TenantCache;
use App\Platform\Tenancy\Tenancy;
use Brick\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Credit for paid channels (decision 65). A message is charged before it is handed to the
 * provider and refunded if the provider refuses it, so two sends can never spend the same
 * rupee. The school's own wallet is used first, then its organization's.
 */
final class Wallets
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /** The price of a message of this many units, from config until plans exist. */
    public static function price(Channel $channel, int $units): Money
    {
        $each = config("messaging.prices.{$channel->value}") ?? throw new InvalidArgumentException("No price for {$channel->value}.");

        return Money::of((string) $each, 'INR')->multipliedBy($units);
    }

    /** Take the cost from this school's wallet for the channel. False when there is too little credit. */
    public function charge(Channel $channel, Money $amount, int $units, int $batchId, ?int $messageId): ?CreditTransaction
    {
        return DB::transaction(function () use ($channel, $amount, $units, $batchId, $messageId) {
            foreach ($this->wallets($channel) as $wallet) {
                $balance = Money::of($wallet->balance, 'INR');

                if ($balance->isLessThan($amount)) {
                    continue;
                }

                return $this->post($wallet, 'usage', $amount->negated(), $units, $batchId, $messageId);
            }

            return null;
        });
    }

    /** Give back a charge the provider did not take. */
    public function refund(CreditTransaction $charge, ?int $messageId): void
    {
        DB::transaction(function () use ($charge, $messageId) {
            $wallet = CreditWallet::query()->whereKey($charge->credit_wallet_id)->lockForUpdate()->firstOrFail();
            $this->post($wallet, 'refund', Money::of($charge->amount, 'INR')->negated(), $charge->units, $charge->message_batch_id, $messageId);
        });
    }

    /**
     * Mark that the school's wallet holders were told it ran out today. True only the first time each day,
     * so they are told at most once a day.
     */
    public function claimLowBalanceNotice(Channel $channel): bool
    {
        return DB::transaction(function () use ($channel) {
            $wallet = $this->wallets($channel)->first();
            $today = CarbonImmutable::now(Preferences::TIMEZONE)->toDateString();

            if ($wallet === null || $wallet->low_balance_notified_on?->toDateString() === $today) {
                return $wallet === null && $this->claimWithoutWallet($channel, $today);
            }

            $wallet->forceFill(['low_balance_notified_on' => $today])->save();

            return true;
        });
    }

    /** @return Collection<int, CreditWallet> this school's wallet first, then the organization's, locked */
    private function wallets(Channel $channel): Collection
    {
        $schoolId = $this->tenancy->require()->schoolId;

        return CreditWallet::query()
            ->where('channel', $channel->value)
            ->where(fn ($query) => $query->where('school_id', $schoolId)->orWhereNull('school_id'))
            ->lockForUpdate()
            ->get()
            ->sortBy(fn (CreditWallet $wallet) => $wallet->school_id === null ? 1 : 0)
            ->values();
    }

    private function post(CreditWallet $wallet, string $kind, Money $change, int $units, ?int $batchId, ?int $messageId): CreditTransaction
    {
        $balance = Money::of($wallet->balance, 'INR')->plus($change);
        $wallet->forceFill(['balance' => (string) $balance->getAmount()])->save();

        $entry = new CreditTransaction;
        $entry->forceFill([
            'school_id' => $wallet->school_id,
            'credit_wallet_id' => $wallet->id,
            'kind' => $kind,
            'units' => $units,
            'amount' => (string) $change->getAmount(),
            'balance_after' => (string) $balance->getAmount(),
            'message_batch_id' => $batchId,
            'message_id' => $messageId,
            'created_by' => $this->tenancy->current()?->userId,
        ])->save();

        return $entry;
    }

    /** A school with no wallet at all is told once a day too; the mark is kept in the tenant cache. */
    private function claimWithoutWallet(Channel $channel, string $today): bool
    {
        return app(TenantCache::class)->add("messaging:no-wallet:{$channel->value}:{$today}", true, 86400);
    }
}
