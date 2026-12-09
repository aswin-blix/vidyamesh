<?php

namespace App\Modules\Books\Actions;

use App\Modules\Books\Contracts\ClearingAccounts;
use App\Modules\Books\Enums\AccountKind;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/** A gateway account's clearing account under "Payment Gateway Clearing" (decision 124). */
final class BookClearingAccounts implements ClearingAccounts
{
    public function gateway(LegalEntity $entity, int $gatewayAccountId, string $name): bool
    {
        $key = "gateway_clearing:{$gatewayAccountId}";
        if (AccountMapping::query()->where('legal_entity_id', $entity->id)->where('system_key', $key)->exists()) {
            return true;
        }
        $group = AccountMapping::query()->with('account')->where('legal_entity_id', $entity->id)->where('system_key', 'gateway_group')->first()?->account;
        if ($group === null) {
            return false;
        }

        return DB::transaction(function () use ($entity, $group, $key, $name) {
            $account = Account::query()->create([
                'legal_entity_id' => $entity->id, 'code' => SetUpBooks::nextCode($entity, (int) $group->code), 'name' => $name,
                'kind' => AccountKind::Asset, 'parent_id' => $group->id,
            ]);
            AccountMapping::query()->create(['legal_entity_id' => $entity->id, 'system_key' => $key, 'account_id' => $account->id]);

            return true;
        });
    }
}
