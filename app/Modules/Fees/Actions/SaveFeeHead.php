<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Books\Models\Account;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Adds, changes, archives and brings back fee heads (decision 111). A head is collected for an
 * active legal entity whose books are set up, settles to one of that entity's active bank
 * accounts, and is posted to an active account of its books: income, or a liability for a deposit.
 * Only a fee charged by the period is charged for part of the year. The database checks the
 * entity, bank account and account again.
 */
final class SaveFeeHead
{
    /**
     * @param  array{name: string, name_local?: ?string, code?: ?string, group?: ?string, kind: string, legal_entity: string, bank_account: string, account: string,
     *     gst_rate?: ?string, is_optional?: bool, is_pro_rated?: bool, allocation_priority?: ?int}  $input
     */
    public function save(?FeeHead $head, array $input): FeeHead
    {
        $kind = FeeHeadKind::from($input['kind']);
        $entity = LegalEntity::query()->where('ulid', $input['legal_entity'])->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['legal_entity' => __('fees.entity_unknown')]);
        if (! Account::query()->where('legal_entity_id', $entity->id)->exists()) {
            throw ValidationException::withMessages(['legal_entity' => __('fees.books_not_set_up', ['name' => $entity->name])]);
        }
        $bank = BankAccount::query()->where('ulid', $input['bank_account'])->where('legal_entity_id', $entity->id)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['bank_account' => __('fees.bank_account_unknown', ['name' => $entity->name])]);
        $account = Account::query()->where('ulid', $input['account'])->where('legal_entity_id', $entity->id)
            ->where('is_group', false)->where('is_active', true)->first();
        if ($account === null || $account->kind->value !== $kind->accountKind()) {
            throw ValidationException::withMessages(['account' => __("fees.account_must_be_{$kind->accountKind()}")]);
        }
        $group = null;
        if (($input['group'] ?? null) !== null && $input['group'] !== '') {
            $group = FeeGroup::query()->active()->where('ulid', $input['group'])->first()
                ?? throw ValidationException::withMessages(['group' => __('fees.group_unknown')]);
        }
        $proRated = (bool) ($input['is_pro_rated'] ?? false);
        if ($proRated && $kind !== FeeHeadKind::Recurring) {
            throw ValidationException::withMessages(['is_pro_rated' => __('fees.pro_rata_recurring_only')]);
        }

        if ($head !== null && $head->kind !== $kind && ($in = SaveFeeStructure::headInUse($head)) !== null) {
            throw ValidationException::withMessages(['kind' => __('fees.head_kind_in_use', ['name' => $head->name, 'structure' => $in])]);
        }
        // What students are charged is worked out from these (decision 113).
        $optional = (bool) ($input['is_optional'] ?? false);
        if ($head !== null && ($head->is_optional !== $optional || $head->is_pro_rated !== $proRated) && ($in = SaveFeeStructure::headInUse($head)) !== null) {
            throw ValidationException::withMessages([($head->is_optional !== $optional ? 'is_optional' : 'is_pro_rated') => __('fees.head_charging_in_use', ['name' => $head->name, 'structure' => $in])]);
        }

        $head ??= new FeeHead;
        $head->fill([
            'name' => trim($input['name']),
            'name_local' => self::blank($input['name_local'] ?? null),
            'code' => self::blank($input['code'] ?? null),
            'fee_group_id' => $group?->id,
            'kind' => $kind,
            'legal_entity_id' => $entity->id,
            'bank_account_id' => $bank->id,
            'account_id' => $account->id,
            'gst_rate' => self::blank($input['gst_rate'] ?? null),
            'is_optional' => (bool) ($input['is_optional'] ?? false),
            'is_pro_rated' => $proRated,
            'allocation_priority' => $input['allocation_priority'] ?? $head->allocation_priority ?? 100,
        ]);

        return $this->guard($head);
    }

    public function archive(FeeHead $head): FeeHead
    {
        if (($in = SaveFeeStructure::headInUse($head)) !== null) {
            throw ValidationException::withMessages(['head' => __('fees.head_in_structure', ['name' => $head->name, 'structure' => $in])]);
        }
        $head->forceFill(['archived_at' => now()])->save();

        return $head;
    }

    public function restore(FeeHead $head): FeeHead
    {
        if ($head->group !== null && $head->group->archived_at !== null) {
            throw ValidationException::withMessages(['group' => __('fees.group_archived', ['name' => $head->group->name])]);
        }
        $head->forceFill(['archived_at' => null]);

        return $this->guard($head);
    }

    private function guard(FeeHead $head): FeeHead
    {
        try {
            DB::transaction(fn () => $head->save());
        } catch (UniqueConstraintViolationException $e) {
            $field = str_contains($e->getMessage(), 'fee_heads_code_unique') ? 'code' : 'name';
            throw ValidationException::withMessages([$field => __("fees.head_{$field}_taken", ['value' => (string) $head->getAttribute($field)])]);
        }

        return $head;
    }

    private static function blank(?string $value): ?string
    {
        $value = $value === null ? null : trim($value);

        return $value === '' ? null : $value;
    }
}
