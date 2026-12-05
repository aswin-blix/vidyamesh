<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\SaveBankAccount;
use App\Modules\SchoolSetup\Actions\SaveLegalEntity;
use App\Modules\SchoolSetup\Enums\AccountingBasis;
use App\Modules\SchoolSetup\Enums\BankAccountType;
use App\Modules\SchoolSetup\Enums\LegalEntityKind;
use App\Modules\SchoolSetup\Http\Requests\SaveBankAccountRequest;
use App\Modules\SchoolSetup\Http\Requests\SaveLegalEntityRequest;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Identity\Models\User;
use App\Support\IndianIds;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The organization's legal entities and their bank accounts (decision 79). Numbers are always masked. */
class LegalEntityController
{
    public function index(): JsonResponse
    {
        $entities = LegalEntity::query()->with(['bankAccounts' => fn ($q) => $q->orderByDesc('is_active')->orderBy('bank_name')->orderBy('id')])
            ->orderByDesc('is_active')->orderBy('name')->get();

        return response()->json([
            'data' => $entities->map(fn (LegalEntity $e) => $this->entity($e))->all(),
            'meta' => [
                'kinds' => array_map(fn (LegalEntityKind $k) => $k->value, LegalEntityKind::cases()),
                'accounting_bases' => array_map(fn (AccountingBasis $b) => $b->value, AccountingBasis::cases()),
                'account_types' => array_map(fn (BankAccountType $t) => $t->value, BankAccountType::cases()),
            ],
        ]);
    }

    public function store(SaveLegalEntityRequest $request, SaveLegalEntity $save): JsonResponse
    {
        return response()->json(['data' => $this->entity($save->handle(null, $request->validated()))], 201);
    }

    public function update(SaveLegalEntityRequest $request, string $entity, SaveLegalEntity $save): JsonResponse
    {
        $row = LegalEntity::query()->with('bankAccounts')->where('ulid', $entity)->firstOrFail();

        return response()->json(['data' => $this->entity($save->handle($row, $request->validated()))]);
    }

    public function storeAccount(SaveBankAccountRequest $request, string $entity, SaveBankAccount $save): JsonResponse
    {
        $row = LegalEntity::query()->where('ulid', $entity)->firstOrFail();
        $account = $save->handle($row, null, $request->validated(), $this->user($request));

        return response()->json(['data' => $this->account($account)], 201);
    }

    public function updateAccount(SaveBankAccountRequest $request, string $account, SaveBankAccount $save): JsonResponse
    {
        $row = BankAccount::query()->with('legalEntity')->where('ulid', $account)->firstOrFail();
        $account = $save->handle($row->legalEntity, $row, $request->validated(), $this->user($request));

        return response()->json(['data' => $this->account($account)]);
    }

    private function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }

    /** @return array<string, mixed> */
    private function entity(LegalEntity $entity): array
    {
        return [
            'id' => $entity->ulid,
            'name' => $entity->name,
            'kind' => $entity->kind->value,
            'pan' => IndianIds::maskPan($entity->pan),
            'tan' => $entity->tan,
            'gstin' => $entity->gstin,
            'registration_no' => $entity->registration_no,
            'address' => $entity->address,
            'accounting_basis' => $entity->accounting_basis?->value,
            'books_start_on' => $entity->books_start_on?->toDateString(),
            'is_active' => $entity->is_active,
            'bank_accounts' => $entity->bankAccounts->map(fn (BankAccount $a) => $this->account($a))->values()->all(),
        ];
    }

    /** @return array<string, mixed> */
    private function account(BankAccount $account): array
    {
        return [
            'id' => $account->ulid,
            'bank_name' => $account->bank_name,
            'branch' => $account->branch,
            'account_no' => $account->maskedNumber(),
            'ifsc' => $account->ifsc,
            'account_type' => $account->account_type->value,
            'is_active' => $account->is_active,
        ];
    }
}
