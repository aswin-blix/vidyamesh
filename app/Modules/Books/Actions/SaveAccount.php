<?php

namespace App\Modules\Books\Actions;

use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds and changes accounts of an entity's chart (decision 110). An account sits in a group of
 * the same kind; its kind never changes. An account a posting rule uses (it has a system key)
 * cannot be made inactive, nor a group with active accounts in it. Nothing is deleted.
 */
final class SaveAccount
{
    /** @param  array{code: string, name: string, parent: string, is_group?: bool}  $input */
    public function create(LegalEntity $entity, array $input): Account
    {
        $parent = $this->group($entity, $input['parent']);

        return $this->guard($input['code'], fn () => Account::query()->create([
            'legal_entity_id' => $entity->id, 'code' => $input['code'], 'name' => $input['name'], 'kind' => $parent->kind,
            'parent_id' => $parent->id, 'is_group' => (bool) ($input['is_group'] ?? false), 'is_contra' => $parent->is_contra,
        ]));
    }

    /** @param  array{code: string, name: string, parent?: ?string, is_active: bool}  $input */
    public function update(Account $account, array $input): Account
    {
        $entity = LegalEntity::query()->findOrFail($account->legal_entity_id);
        $fields = ['code' => $input['code'], 'name' => $input['name'], 'is_active' => $input['is_active']];
        if ($account->parent_id !== null && ($input['parent'] ?? null) !== null) {
            $parent = $this->group($entity, (string) $input['parent']);
            if ($parent->kind !== $account->kind) {
                throw ValidationException::withMessages(['parent' => __('accounting.parent_kind')]);
            }
            if ($this->within($parent, $account)) {
                throw ValidationException::withMessages(['parent' => __('accounting.parent_inside')]);
            }
            $fields['parent_id'] = $parent->id;
        }
        if ($account->is_active && ! $input['is_active']) {
            $key = AccountMapping::query()->where('account_id', $account->id)->value('system_key');
            if ($key !== null) {
                $label = str_starts_with($key, 'bank:') ? 'bank' : (str_starts_with($key, 'gateway_clearing:') ? 'gateway_clearing' : $key);
                throw ValidationException::withMessages(['is_active' => __('accounting.account_in_use', ['key' => __("accounting.keys.{$label}")])]);
            }
            if (Account::query()->where('parent_id', $account->id)->where('is_active', true)->exists()) {
                throw ValidationException::withMessages(['is_active' => __('accounting.group_has_accounts')]);
            }
        }

        return $this->guard($input['code'], fn () => tap($account->fill($fields))->save());
    }

    /** Whether the group is the account itself or sits somewhere under it. */
    private function within(Account $group, Account $account): bool
    {
        for ($at = $group, $steps = 0; $at !== null && $steps < 20; $at = $at->parent_id === null ? null : Account::query()->find($at->parent_id), $steps++) {
            if ($at->id === $account->id) {
                return true;
            }
        }

        return false;
    }

    private function group(LegalEntity $entity, string $ulid): Account
    {
        $group = Account::query()->where('legal_entity_id', $entity->id)->where('ulid', $ulid)->where('is_group', true)->first();

        return $group ?? throw ValidationException::withMessages(['parent' => __('accounting.parent_unknown')]);
    }

    /**
     * @param  \Closure(): Account  $save
     */
    private function guard(string $code, \Closure $save): Account
    {
        try {
            return DB::transaction(fn () => $save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => __('accounting.code_taken', ['code' => $code])]);
        }
    }
}
