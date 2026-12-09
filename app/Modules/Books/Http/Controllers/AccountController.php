<?php

namespace App\Modules\Books\Http\Controllers;

use App\Modules\Books\Actions\SaveAccount;
use App\Modules\Books\Actions\SetUpBooks;
use App\Modules\Books\Http\Requests\SaveAccountRequest;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/** An entity's chart of accounts (decision 110): its groups and accounts in code order, and which a rule uses. */
class AccountController
{
    public function index(string $entity): JsonResponse
    {
        $found = $this->entity($entity);
        $accounts = Account::query()->where('legal_entity_id', $found->id)->get();
        $byId = $accounts->keyBy('id');
        $keys = AccountMapping::query()->where('legal_entity_id', $found->id)->get()->groupBy('account_id');

        return response()->json([
            'data' => $accounts->sortBy(fn (Account $a) => $a->code, SORT_NATURAL)->map(fn (Account $a) => [
                'id' => $a->ulid,
                'code' => $a->code,
                'name' => $a->name,
                'kind' => $a->kind->value,
                'is_group' => $a->is_group,
                'is_contra' => $a->is_contra,
                'is_active' => $a->is_active,
                'parent' => $a->parent_id === null ? null : $byId->get($a->parent_id)?->ulid,
                'depth' => $this->depth($a, $byId->all()),
                'bank' => $a->bank_account_id !== null,
                'keys' => ($keys[$a->id] ?? collect())->pluck('system_key')->map(fn (string $k) => self::label($k))->unique()->values()->all(),
            ])->values()->all(),
            'meta' => ['entity' => ['id' => $found->ulid, 'name' => $found->name]],
        ]);
    }

    public function store(SaveAccountRequest $request, string $entity, SaveAccount $save): JsonResponse
    {
        /** @var array{code: string, name: string, parent: string, is_group?: bool} $input */
        $input = $request->validated();
        $save->create($this->entity($entity), $input);

        return $this->index($entity)->setStatusCode(201);
    }

    public function update(SaveAccountRequest $request, string $account, SaveAccount $save): JsonResponse
    {
        $found = Account::query()->where('ulid', $account)->firstOrFail();
        /** @var array{code: string, name: string, parent?: ?string, is_active: bool} $input */
        $input = $request->validated();
        $save->update($found, $input);

        return $this->index(LegalEntity::query()->findOrFail($found->legal_entity_id)->ulid);
    }

    public function addBankAccounts(string $entity): JsonResponse
    {
        $found = $this->entity($entity);
        $added = DB::transaction(fn () => SetUpBooks::addBankAccounts($found));

        return $this->index($entity)->setStatusCode($added > 0 ? 201 : 200);
    }

    private function entity(string $ulid): LegalEntity
    {
        $entity = LegalEntity::query()->where('ulid', $ulid)->firstOrFail();
        abort_unless(Account::query()->where('legal_entity_id', $entity->id)->exists(), 404);

        return $entity;
    }

    /** @param  array<int, Account>  $byId */
    private function depth(Account $account, array $byId): int
    {
        $depth = 0;
        while ($account->parent_id !== null && isset($byId[$account->parent_id]) && $depth < 10) {
            $account = $byId[$account->parent_id];
            $depth++;
        }

        return $depth;
    }

    /** A bank account's or a gateway account's own key is shown by its kind. */
    private static function label(string $key): string
    {
        return str_starts_with($key, 'bank:') ? 'bank' : (str_starts_with($key, 'gateway_clearing:') ? 'gateway_clearing' : $key);
    }
}
