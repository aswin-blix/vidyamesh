<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Gateway\GatewayAccounts;
use App\Modules\Fees\Gateway\Gateways;
use App\Modules\Fees\Http\Requests\ConnectGatewayRequest;
use App\Modules\Fees\Models\GatewayAccount;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\PasswordConfirmation;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Online payments (decision 124): each legal entity's merchant account with the payment
 * gateway. The secrets are never sent back; the key ID only with all but its last four hidden.
 * Connecting asks for the person's password again.
 */
class GatewayController
{
    public function index(UserDirectory $users): JsonResponse
    {
        $entities = LegalEntity::query()->where('is_active', true)->orderBy('name')->get();
        $accounts = GatewayAccount::query()->with('settlementAccount')->where('is_active', true)->get()->keyBy('legal_entity_id');
        $banks = BankAccount::query()->whereIn('legal_entity_id', $entities->pluck('id'))->where('is_active', true)->orderBy('bank_name')->get()->groupBy('legal_entity_id');
        $names = $users->names(array_values(array_unique($accounts->pluck('connected_by')->all())));

        return response()->json([
            'data' => $entities->map(fn (LegalEntity $e) => [
                'id' => $e->ulid,
                'name' => $e->name,
                'bank_accounts' => $banks->get($e->id, collect())->map(fn (BankAccount $b) => ['id' => $b->ulid, 'label' => "{$b->bank_name} {$b->maskedNumber()}"])->values()->all(),
                'account' => ($a = $accounts->get($e->id)) === null ? null : self::account($a, $names[$a->connected_by] ?? null),
            ])->values()->all(),
            'meta' => ['providers' => Gateways::providers()],
        ]);
    }

    public function connect(ConnectGatewayRequest $request, GatewayAccounts $accounts, PasswordConfirmation $passwords): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $passwords->confirm($user, (string) $request->validated('password'));
        $entity = LegalEntity::query()->where('ulid', $request->validated('entity'))->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['entity' => __('fees.counter.entity_unknown')]);
        $bank = BankAccount::query()->where('ulid', $request->validated('settlement_bank_account'))->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['settlement_bank_account' => __('fees.gateway.bank_other_entity')]);
        $account = $accounts->connect($entity, (string) $request->validated('provider'), trim((string) $request->validated('key_id')),
            trim((string) $request->validated('key_secret')), trim((string) $request->validated('webhook_secret')), $bank);

        return response()->json(['data' => self::account($account->load('settlementAccount'), $user->name)], 201);
    }

    public function end(string $account, GatewayAccounts $accounts): JsonResponse
    {
        $model = GatewayAccount::query()->where('ulid', $account)->firstOrFail();
        $accounts->end($model);

        return response()->json(['data' => ['ended' => true]]);
    }

    /** @return array<string, mixed> */
    private static function account(GatewayAccount $a, ?string $connectedBy): array
    {
        return [
            'id' => $a->ulid,
            'provider' => $a->provider,
            'key_id' => $a->maskedKeyId(),
            // Razorpay's test keys start rzp_test_: no real money moves through them.
            'test_mode' => $a->provider === GatewayAccount::FAKE || str_starts_with($a->key_id, 'rzp_test_'),
            'settlement_account' => "{$a->settlementAccount->bank_name} {$a->settlementAccount->maskedNumber()}",
            'connected_by' => $connectedBy,
            'connected_at' => $a->created_at->toIso8601String(),
        ];
    }
}
