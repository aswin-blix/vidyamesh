<?php

namespace App\Modules\Fees\Gateway;

use App\Modules\Books\Contracts\ClearingAccounts;
use App\Modules\Fees\Models\GatewayAccount;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Connects a legal entity's own merchant account (decision 124): the keys are tried with the
 * provider first, and only keys that work are kept, encrypted. Connecting again ends the account
 * before, in one transaction. The account's clearing account is opened in the entity's books.
 */
final class GatewayAccounts
{
    public function __construct(
        private readonly Gateways $gateways,
        private readonly ClearingAccounts $clearing,
        private readonly Tenancy $tenancy,
    ) {}

    /** The entity's account that takes payments now, if any. */
    public static function active(LegalEntity $entity): ?GatewayAccount
    {
        return GatewayAccount::query()->where('legal_entity_id', $entity->id)->where('is_active', true)->first();
    }

    public function connect(LegalEntity $entity, string $provider, string $keyId, string $keySecret, string $webhookSecret, BankAccount $settlement): GatewayAccount
    {
        if ($settlement->legal_entity_id !== $entity->id) {
            throw ValidationException::withMessages(['settlement_bank_account' => __('fees.gateway.bank_other_entity')]);
        }
        $refusal = $this->gateways->for($provider)->check($keyId, $keySecret);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['key_secret' => __("fees.gateway.{$refusal}")]);
        }
        $userId = (int) $this->tenancy->require()->userId;

        return DB::transaction(function () use ($entity, $provider, $keyId, $keySecret, $webhookSecret, $settlement, $userId) {
            $before = GatewayAccount::query()->where('legal_entity_id', $entity->id)->where('is_active', true)->lockForUpdate()->first();
            $before?->forceFill(['is_active' => false, 'ended_at' => CarbonImmutable::now('UTC'), 'ended_by' => $userId])->save();
            $account = GatewayAccount::query()->create([
                'legal_entity_id' => $entity->id, 'provider' => $provider, 'key_id' => $keyId, 'key_secret' => $keySecret,
                'webhook_secret' => $webhookSecret, 'settlement_bank_account_id' => $settlement->id, 'is_active' => true,
                'connected_by' => $userId, 'checked_at' => CarbonImmutable::now('UTC'),
            ]);
            $this->clearing->gateway($entity, $account->id, __('fees.gateway.clearing_name', ['provider' => __("fees.gateway.providers.{$provider}"), 'key' => mb_substr($account->key_id, -4)]));

            return $account;
        });
    }

    /** Stops taking payments through the account; what it already took stays. */
    public function end(GatewayAccount $account): GatewayAccount
    {
        if (! $account->is_active) {
            throw ValidationException::withMessages(['account' => __('fees.gateway.already_ended')]);
        }
        $account->forceFill(['is_active' => false, 'ended_at' => CarbonImmutable::now('UTC'), 'ended_by' => (int) $this->tenancy->require()->userId])->save();

        return $account;
    }
}
