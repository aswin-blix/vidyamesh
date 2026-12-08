<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Books\Models\Account;
use App\Modules\Fees\Actions\AddUsualFeeHeads;
use App\Modules\Fees\Actions\SaveFeeGroup;
use App\Modules\Fees\Actions\SaveFeeHead;
use App\Modules\Fees\Enums\AllocationOrder;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Http\Requests\AddUsualFeeHeadsRequest;
use App\Modules\Fees\Http\Requests\SaveFeeGroupRequest;
use App\Modules\Fees\Http\Requests\SaveFeeHeadRequest;
use App\Modules\Fees\Http\Requests\SaveFeeSettingsRequest;
use App\Modules\Fees\Models\FeeGroup;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeSettings;
use App\Modules\Fees\Support\UsualFeeHeads;
use App\Modules\SchoolSetup\Models\BankAccount;
use App\Modules\SchoolSetup\Models\LegalEntity;
use Illuminate\Http\JsonResponse;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Fee heads (decision 111): the school's fee groups and heads, with the entities, bank
 * accounts and accounts of the books a head can name. Every change answers the whole page again.
 */
class FeeHeadController
{
    public function index(): JsonResponse
    {
        $groups = FeeGroup::query()->orderBy('sort_order')->orderBy('name')->get();
        $heads = FeeHead::query()->with(['legalEntity', 'bankAccount', 'account'])->get()
            ->sortBy([fn (FeeHead $a, FeeHead $b) => [$a->archived_at !== null, $a->allocation_priority, $a->name] <=> [$b->archived_at !== null, $b->allocation_priority, $b->name]])->values();
        $groupUlids = $groups->pluck('ulid', 'id');
        $taken = $heads->whereNull('archived_at')->map(fn (FeeHead $h) => mb_strtolower($h->name))->all();

        return response()->json([
            'data' => [
                'groups' => $groups->map(fn (FeeGroup $g) => [
                    'id' => $g->ulid, 'name' => $g->name, 'sort_order' => $g->sort_order, 'archived' => $g->archived_at !== null,
                    'heads' => $heads->where('fee_group_id', $g->id)->whereNull('archived_at')->count(),
                ])->values()->all(),
                'heads' => $heads->map(fn (FeeHead $h) => [
                    'id' => $h->ulid, 'name' => $h->name, 'name_local' => $h->name_local, 'code' => $h->code,
                    'group' => $h->fee_group_id === null ? null : $groupUlids[$h->fee_group_id],
                    'kind' => $h->kind->value,
                    'legal_entity' => ['id' => $h->legalEntity->ulid, 'name' => $h->legalEntity->name],
                    'bank_account' => ['id' => $h->bankAccount->ulid, 'label' => "{$h->bankAccount->bank_name} {$h->bankAccount->maskedNumber()}"],
                    'account' => ['id' => $h->account->ulid, 'label' => "{$h->account->code} {$h->account->name}"],
                    'gst_rate' => $h->gst_rate, 'is_optional' => $h->is_optional, 'is_pro_rated' => $h->is_pro_rated,
                    'allocation_priority' => $h->allocation_priority, 'archived' => $h->archived_at !== null,
                ])->all(),
                // How payments settle dues (decision 118).
                'allocation_order' => FeeSettings::current()->allocation_order->value,
                // What a bounced cheque costs the family (decision 122).
                'bounce_fee_head' => FeeSettings::current()->bounceHead?->ulid,
                'bounce_charge' => FeeSettings::current()->bounce_charge,
            ],
            'meta' => [
                'kinds' => array_map(fn (FeeHeadKind $k) => $k->value, FeeHeadKind::cases()),
                'entities' => $this->entities(),
                'usual' => collect(UsualFeeHeads::all())->map(fn (array $u, string $key) => [
                    'key' => $key, 'name' => $u['name'], 'group' => $u['group'], 'kind' => $u['kind']->value, 'is_optional' => $u['optional'],
                    'exists' => in_array(mb_strtolower($u['name']), $taken, true),
                ])->values()->all(),
            ],
        ]);
    }

    public function storeGroup(SaveFeeGroupRequest $request, SaveFeeGroup $save): JsonResponse
    {
        /** @var array{name: string, sort_order?: ?int} $input */
        $input = $request->validated();
        $save->save(null, $input);

        return $this->index()->setStatusCode(201);
    }

    public function updateGroup(SaveFeeGroupRequest $request, string $group, SaveFeeGroup $save): JsonResponse
    {
        /** @var array{name: string, sort_order?: ?int} $input */
        $input = $request->validated();
        $save->save($this->group($group), $input);

        return $this->index();
    }

    public function archiveGroup(string $group, SaveFeeGroup $save): JsonResponse
    {
        $save->archive($this->group($group));

        return $this->index();
    }

    public function restoreGroup(string $group, SaveFeeGroup $save): JsonResponse
    {
        $save->restore($this->group($group));

        return $this->index();
    }

    public function store(SaveFeeHeadRequest $request, SaveFeeHead $save): JsonResponse
    {
        /** @var array{name: string, kind: string, legal_entity: string, bank_account: string, account: string} $input */
        $input = $request->validated();
        $save->save(null, $input);

        return $this->index()->setStatusCode(201);
    }

    public function update(SaveFeeHeadRequest $request, string $head, SaveFeeHead $save): JsonResponse
    {
        /** @var array{name: string, kind: string, legal_entity: string, bank_account: string, account: string} $input */
        $input = $request->validated();
        $save->save($this->head($head), $input);

        return $this->index();
    }

    public function archive(string $head, SaveFeeHead $save): JsonResponse
    {
        $save->archive($this->head($head));

        return $this->index();
    }

    public function restore(string $head, SaveFeeHead $save): JsonResponse
    {
        $save->restore($this->head($head));

        return $this->index();
    }

    public function addUsual(AddUsualFeeHeadsRequest $request, AddUsualFeeHeads $usual): JsonResponse
    {
        /** @var list<string> $keys */
        $keys = $request->validated('keys');
        $result = $usual->add((string) $request->validated('legal_entity'), (string) $request->validated('bank_account'), $keys);

        /** @var array<string, mixed> $page */
        $page = $this->index()->getData(true);

        return response()->json([...$page, 'result' => $result], count($result['added']) > 0 ? 201 : 200);
    }

    private function group(string $ulid): FeeGroup
    {
        return FeeGroup::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function head(string $ulid): FeeHead
    {
        return FeeHead::query()->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * The active legal entities a head can be for: whether their books are set up, their active
     * bank accounts, and the accounts of their books a head can be posted to.
     *
     * @return list<array<string, mixed>>
     */
    private function entities(): array
    {
        $entities = LegalEntity::query()->where('is_active', true)->orderBy('name')->get();
        $banks = BankAccount::query()->whereIn('legal_entity_id', $entities->modelKeys())->where('is_active', true)->orderBy('bank_name')->get()->groupBy('legal_entity_id');
        $accounts = Account::query()->whereIn('legal_entity_id', $entities->modelKeys())->where('is_group', false)->where('is_active', true)
            ->whereIn('kind', ['income', 'liability'])->get()->sortBy('code', SORT_NATURAL)->groupBy('legal_entity_id');

        return array_values($entities->map(fn (LegalEntity $e) => [
            'id' => $e->ulid,
            'name' => $e->name,
            'books_set_up' => isset($accounts[$e->id]),
            'bank_accounts' => ($banks[$e->id] ?? collect())->map(fn (BankAccount $b) => ['id' => $b->ulid, 'label' => "{$b->bank_name} {$b->maskedNumber()}"])->values()->all(),
            'accounts' => ($accounts[$e->id] ?? collect())->map(fn (Account $a) => ['id' => $a->ulid, 'label' => "{$a->code} {$a->name}", 'kind' => $a->kind->value])->values()->all(),
        ])->all());
    }

    /** The order in which payments settle a student's dues (decision 118). */
    public function saveSettings(SaveFeeSettingsRequest $request): JsonResponse
    {
        $settings = FeeSettings::query()->first() ?? new FeeSettings;
        $head = $request->validated('bounce_fee_head');
        $bounceHead = empty($head) ? null : FeeHead::query()->active()->where('ulid', $head)
            ->whereIn('kind', [FeeHeadKind::Fine->value, FeeHeadKind::Charge->value])->first();
        if (! empty($head) && $bounceHead === null) {
            throw ValidationException::withMessages(['bounce_fee_head' => __('fees.cheque.bounce_head_kind')]);
        }
        $settings->fill([
            'allocation_order' => AllocationOrder::from((string) $request->validated('allocation_order')),
            'bounce_fee_head_id' => $bounceHead?->id,
            'bounce_charge' => $bounceHead === null ? null : (string) $request->validated('bounce_charge'),
            'updated_by' => $request->user()?->id,
        ])->save();

        return $this->index();
    }
}
