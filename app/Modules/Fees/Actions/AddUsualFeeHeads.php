<?php

namespace App\Modules\Fees\Actions;

use App\Modules\Books\Models\Account;
use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * "Add the usual fee heads" (decision 111): the ticked heads of UsualFeeHeads for one legal entity
 * and bank account, each in its usual group (added when the school has none of that name) and
 * posted to the account of the template's code in the entity's books. A head the school already
 * has by name is left alone; one whose account is no longer in the chart is skipped and named.
 */
final class AddUsualFeeHeads
{
    public function __construct(private readonly SaveFeeHead $heads) {}

    /**
     * @param  list<string>  $keys
     * @return array{added: list<string>, skipped: list<string>}
     */
    public function add(string $entityUlid, string $bankUlid, array $keys): array
    {
        $usual = UsualFeeHeads::all();
        $entity = LegalEntity::query()->where('ulid', $entityUlid)->where('is_active', true)->first()
            ?? throw ValidationException::withMessages(['legal_entity' => __('fees.entity_unknown')]);
        $bank = BankAccount::query()->where('ulid', $bankUlid)->where('legal_entity_id', $entity->id)->first()
            ?? throw ValidationException::withMessages(['bank_account' => __('fees.bank_account_unknown', ['name' => $entity->name])]);
        $taken = FeeHead::query()->active()->pluck('name')->map(fn (string $n) => mb_strtolower($n))->all();

        return DB::transaction(function () use ($usual, $keys, $entity, $bank, $taken) {
            $added = [];
            $skipped = [];
            foreach (array_values(array_intersect(array_keys($usual), $keys)) as $key) {
                $item = $usual[$key];
                if (in_array(mb_strtolower($item['name']), $taken, true)) {
                    continue;
                }
                $account = Account::query()->where('legal_entity_id', $entity->id)->where('code', $item['account'])
                    ->where('is_group', false)->where('is_active', true)->where('kind', $item['kind']->accountKind())->first();
                if ($account === null) {
                    $skipped[] = $item['name'];

                    continue;
                }
                $group = FeeGroup::query()->active()->get()->first(fn (FeeGroup $g) => mb_strtolower($g->name) === mb_strtolower($item['group']))
                    ?? FeeGroup::query()->create(['name' => $item['group'], 'sort_order' => count($added)]);
                $this->heads->save(null, [
                    'name' => $item['name'], 'group' => $group->ulid, 'kind' => $item['kind']->value, 'legal_entity' => $entity->ulid,
                    'bank_account' => $bank->ulid, 'account' => $account->ulid, 'is_optional' => $item['optional'], 'is_pro_rated' => $item['pro_rated'],
                    'allocation_priority' => $item['priority'],
                ]);
                $added[] = $item['name'];
            }

            return ['added' => $added, 'skipped' => $skipped];
        });
    }
}
