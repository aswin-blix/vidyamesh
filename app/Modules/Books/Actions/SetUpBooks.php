<?php

namespace App\Modules\Books\Actions;

use App\Modules\Books\Enums\AccountKind;
use App\Modules\Books\Models\Account;
use App\Modules\Books\Models\AccountMapping;
use App\Modules\Books\Models\FiscalYear;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens a legal entity's books (decision 110): the chart of accounts from the template, an
 * account for each of its bank accounts, the system keys mapped, and the fiscal year that holds
 * the day the books start. Done once per entity; the basis may still be chosen later, but
 * nothing is posted before it is.
 */
final class SetUpBooks
{
    public function __construct(private readonly FiscalYears $years) {}

    public function run(LegalEntity $entity): FiscalYear
    {
        if (! $entity->is_active) {
            throw ValidationException::withMessages(['entity' => __('accounting.entity_inactive', ['name' => $entity->name])]);
        }
        if (Account::query()->where('legal_entity_id', $entity->id)->exists()) {
            throw ValidationException::withMessages(['entity' => __('accounting.already_set_up', ['name' => $entity->name])]);
        }
        $start = $entity->books_start_on ?? CarbonImmutable::now('Asia/Kolkata')->startOfDay();

        return DB::transaction(function () use ($entity, $start) {
            /** @var array<string, array{0: string, 1: string, 2: ?string, 3: bool, 4: ?string, 5: bool}> $template */
            $template = require __DIR__.'/../chart_template.php';
            $made = [];
            foreach ($template as $code => [$name, $kind, $parent, $group, $key, $contra]) {
                $account = Account::query()->create([
                    'legal_entity_id' => $entity->id, 'code' => (string) $code, 'name' => $name, 'kind' => AccountKind::from($kind),
                    'parent_id' => $parent === null ? null : $made[$parent]->id, 'is_group' => $group, 'is_contra' => $contra,
                ]);
                $made[(string) $code] = $account;
                if ($key !== null) {
                    AccountMapping::query()->create(['legal_entity_id' => $entity->id, 'system_key' => $key, 'account_id' => $account->id]);
                }
            }
            self::addBankAccounts($entity);

            return $this->years->add($entity, FiscalYears::startOfYear($start));
        });
    }

    /**
     * An account in "Bank Accounts" for each active bank account of the entity that has none yet,
     * mapped as bank:{id}, in the group mapped as bank_group. Answers how many were added.
     */
    public static function addBankAccounts(LegalEntity $entity): int
    {
        $mapping = AccountMapping::query()->with('account')->where('legal_entity_id', $entity->id)->where('system_key', 'bank_group')->first()
            ?? throw ValidationException::withMessages(['entity' => __('accounting.no_bank_group')]);
        $group = $mapping->account;
        $known = Account::query()->where('legal_entity_id', $entity->id)->whereNotNull('bank_account_id')->pluck('bank_account_id')->all();
        $added = 0;
        foreach (BankAccount::query()->where('legal_entity_id', $entity->id)->where('is_active', true)->whereNotIn('id', $known)->orderBy('id')->get() as $bank) {
            $code = self::nextCode($entity, (int) $group->code);
            $account = Account::query()->create([
                'legal_entity_id' => $entity->id, 'code' => $code, 'name' => "{$bank->bank_name} XXXX{$bank->account_no_last4}",
                'kind' => AccountKind::Asset, 'parent_id' => $group->id, 'bank_account_id' => $bank->id,
            ]);
            AccountMapping::query()->create(['legal_entity_id' => $entity->id, 'system_key' => "bank:{$bank->id}", 'account_id' => $account->id]);
            $added++;
        }

        return $added;
    }

    /** The first free code after the group's own, such as 1211, 1212. */
    private static function nextCode(LegalEntity $entity, int $after): string
    {
        $taken = Account::query()->where('legal_entity_id', $entity->id)->pluck('code')->all();
        $code = $after + 1;
        while (in_array((string) $code, $taken, true)) {
            $code++;
        }

        return (string) $code;
    }
}
