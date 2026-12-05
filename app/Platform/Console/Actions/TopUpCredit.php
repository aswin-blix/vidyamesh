<?php

namespace App\Platform\Console\Actions;

use App\Platform\Messaging\Enums\Channel;
use App\Platform\Messaging\Models\CreditTransaction;
use App\Platform\Messaging\Models\CreditWallet;
use App\Platform\Tenancy\Models\School;
use Brick\Money\Money;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Adds message credit to a school's wallet (decision 65). Run by the platform team from the
 * console until the Super Admin console exists, through the platform connection, so the school
 * is named explicitly.
 */
class TopUpCredit
{
    public function handle(string $schoolSlug, Channel $channel, Money $amount, string $note): CreditTransaction
    {
        if (! $channel->isPaid() || ! $amount->isPositive()) {
            throw new InvalidArgumentException('Only a positive amount on a paid channel can be added.');
        }

        $school = School::on('platform')->where('slug', $schoolSlug)->first()
            ?? throw new InvalidArgumentException("No school [{$schoolSlug}].");

        return DB::connection('platform')->transaction(function () use ($school, $channel, $amount, $note) {
            $wallet = CreditWallet::on('platform')
                ->where('organization_id', $school->organization_id)->where('school_id', $school->id)->where('channel', $channel->value)
                ->lockForUpdate()->first();

            if ($wallet === null) {
                $wallet = new CreditWallet;
                $wallet->setConnection('platform');
                $wallet->forceFill(['organization_id' => $school->organization_id, 'school_id' => $school->id, 'channel' => $channel->value, 'balance' => '0.00'])->save();
            }

            $balance = Money::of($wallet->balance, 'INR')->plus($amount);
            $wallet->forceFill(['balance' => (string) $balance->getAmount()])->save();

            $entry = new CreditTransaction;
            $entry->setConnection('platform');
            $entry->forceFill([
                'organization_id' => $school->organization_id,
                'school_id' => $school->id,
                'credit_wallet_id' => $wallet->id,
                'kind' => 'topup',
                'units' => 0,
                'amount' => (string) $amount->getAmount(),
                'balance_after' => (string) $balance->getAmount(),
                'note' => $note,
            ])->save();

            return $entry;
        });
    }
}
