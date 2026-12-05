<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\PasswordConfirmation;
use Illuminate\Validation\ValidationException;

/**
 * Adds or changes a bank account after the person confirms their password (decision 79).
 * The log keeps only the last four digits of the number.
 */
final class SaveBankAccount
{
    private const FIELDS = ['bank_name', 'branch', 'ifsc', 'account_type', 'is_active'];

    public function __construct(
        private readonly AuditLogger $audit,
        private readonly PasswordConfirmation $passwords,
    ) {}

    /** @param  array<string, mixed>  $data  validated */
    public function handle(LegalEntity $entity, ?BankAccount $account, array $data, User $by): BankAccount
    {
        $this->passwords->confirm($by, (string) $data['password']);

        $adding = $account === null;
        if ($adding && ! $entity->is_active) {
            throw ValidationException::withMessages(['legal_entity' => __('school_setup.entity_inactive')]);
        }

        $account ??= new BankAccount(['legal_entity_id' => $entity->id, 'is_active' => true]);
        $old = $adding ? null : $this->values($account);
        $account->fill(array_intersect_key($data, array_flip(self::FIELDS)));

        $number = $data['account_no'] ?? null;
        if (is_string($number) && ($adding || $number !== $account->account_no)) {
            $taken = BankAccount::query()->where('account_no_hash', BankAccount::hashNumber($number))
                ->when(! $adding, fn ($q) => $q->whereKeyNot($account->id))->exists();
            if ($taken) {
                throw ValidationException::withMessages(['account_no' => __('school_setup.account_no_taken')]);
            }
            $account->setNumber($number);
        }

        if (! $adding && ! $account->isDirty()) {
            return $account;
        }

        $account->save();
        $new = $this->values($account);
        $label = $entity->name.' · '.$account->bank_name.' '.$account->maskedNumber();

        if ($adding) {
            $this->audit->record('school.bank_account_added', $account, null, array_filter($new, fn ($v) => $v !== null), label: $label);
        } else {
            $changed = array_keys(array_diff_assoc(array_map('strval', $new), array_map('strval', (array) $old)));
            $this->audit->record('school.bank_account_updated', $account,
                array_intersect_key((array) $old, array_flip($changed)), array_intersect_key($new, array_flip($changed)), label: $label);
        }

        return $account;
    }

    /** @return array<string, ?string> */
    private function values(BankAccount $account): array
    {
        return [
            'bank_name' => $account->bank_name,
            'branch' => $account->branch,
            'account_no' => $account->maskedNumber(),
            'ifsc' => $account->ifsc,
            'account_type' => $account->account_type->value,
            'is_active' => $account->is_active ? 'yes' : 'no',
        ];
    }
}
