<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Actions\ApproveFeeStructure;
use App\Modules\Fees\Actions\SaveFeeStructure;
use App\Modules\Fees\Actions\StructureInstallments;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\FeeStructureStatus;
use App\Modules\Fees\Enums\InstallmentSchedule;
use App\Modules\Fees\Http\Requests\AddStructureHeadRequest;
use App\Modules\Fees\Http\Requests\CopyFeeStructureRequest;
use App\Modules\Fees\Http\Requests\SaveFeeStructureRequest;
use App\Modules\Fees\Http\Requests\SaveStructureItemRequest;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\FeeStructure;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Stream;
use App\Platform\Approvals\Models\ApprovalRequest;
use Brick\Math\BigDecimal;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Fees → Fee structures (decision 112): a year's structures, each structure with its fee heads'
 * installments, and the steps from draft to approved. Every change answers the structure again.
 */
class FeeStructureController
{
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $years->firstWhere('ulid', (string) $request->query('year')) ?? $years->firstWhere('is_current', true) ?? $years->first();
        $structures = $year === null ? collect() : FeeStructure::query()->where('academic_year_id', $year->id)->with(['items.head', 'replaces'])->get()
            ->sortBy([fn (FeeStructure $a, FeeStructure $b) => [$a->archived_at !== null, $a->name] <=> [$b->archived_at !== null, $b->name]])->values();
        $lookups = $this->lookups();
        $waiting = $this->waiting($structures);

        return response()->json([
            'data' => $structures->map(fn (FeeStructure $s) => $this->summary($s, $lookups, $waiting))->all(),
            'meta' => [
                'year' => $year === null ? null : $year->ulid,
                'years' => $years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'closed' => $y->isClosed(), 'current' => $y->is_current])->values()->all(),
                ...$this->choices($lookups),
            ],
        ]);
    }

    public function show(string $structure): JsonResponse
    {
        return $this->detail($this->structure($structure));
    }

    public function store(SaveFeeStructureRequest $request, SaveFeeStructure $save): JsonResponse
    {
        /** @var array{academic_year: string, name: string, applies_to: array<string, mixed>} $input */
        $input = $request->validated();

        return $this->detail($save->create($input))->setStatusCode(201);
    }

    public function update(SaveFeeStructureRequest $request, string $structure, SaveFeeStructure $save): JsonResponse
    {
        /** @var array{name: string, applies_to: array<string, mixed>} $input */
        $input = $request->validated();

        return $this->detail($save->update($this->structure($structure), $input));
    }

    public function addHead(AddStructureHeadRequest $request, string $structure, StructureInstallments $installments): JsonResponse
    {
        $model = $this->structure($structure);
        $installments->addHead($model, (string) $request->validated('head'), (string) $request->validated('amount'),
            InstallmentSchedule::from((string) $request->validated('schedule')), (int) $request->validated('due_day'));

        return $this->detail($model);
    }

    public function removeHead(string $structure, string $head, StructureInstallments $installments): JsonResponse
    {
        $model = $this->structure($structure);
        $installments->removeHead($model, FeeHead::query()->where('ulid', $head)->firstOrFail());

        return $this->detail($model);
    }

    public function updateItem(SaveStructureItemRequest $request, string $structure, string $item, StructureInstallments $installments): JsonResponse
    {
        $model = $this->structure($structure);
        /** @var array{label: string, period_start: string, period_end: string, due_on: string, amount: string} $input */
        $input = $request->validated();
        $installments->change($this->item($model, $item), $input);

        return $this->detail($model);
    }

    public function removeItem(string $structure, string $item, StructureInstallments $installments): JsonResponse
    {
        $model = $this->structure($structure);
        $installments->remove($this->item($model, $item));

        return $this->detail($model);
    }

    public function askApproval(string $structure, ApproveFeeStructure $approve): JsonResponse
    {
        $model = $this->structure($structure);
        $approve->ask($model);

        return $this->detail($model->refresh());
    }

    public function copy(CopyFeeStructureRequest $request, string $structure, SaveFeeStructure $save): JsonResponse
    {
        $result = $save->copy($this->structure($structure), (string) $request->validated('academic_year'), (string) $request->validated('name'));
        /** @var array<string, mixed> $page */
        $page = $this->detail($result['structure'])->getData(true);

        return response()->json([...$page, 'skipped' => $result['skipped']], 201);
    }

    public function revise(CopyFeeStructureRequest $request, string $structure, SaveFeeStructure $save): JsonResponse
    {
        return $this->detail($save->revise($this->structure($structure), (string) $request->validated('name')))->setStatusCode(201);
    }

    public function archive(string $structure, SaveFeeStructure $save): JsonResponse
    {
        return $this->detail($save->archive($this->structure($structure)));
    }

    public function restore(string $structure, SaveFeeStructure $save): JsonResponse
    {
        return $this->detail($save->restore($this->structure($structure)));
    }

    private function structure(string $ulid): FeeStructure
    {
        return FeeStructure::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function item(FeeStructure $structure, string $ulid): FeeStructureItem
    {
        return FeeStructureItem::query()->where('fee_structure_id', $structure->id)->where('ulid', $ulid)->firstOrFail();
    }

    private function detail(FeeStructure $structure): JsonResponse
    {
        $structure->load(['items.head', 'replaces', 'academicYear']);
        $lookups = $this->lookups();
        $waiting = $this->waiting(collect([$structure]));
        $replacedBy = FeeStructure::query()->active()->where('replaces_id', $structure->id)->first();

        $heads = [];
        foreach ($structure->items->groupBy('fee_head_id') as $items) {
            /** @var FeeStructureItem $first */
            $first = $items->first();
            $head = $first->head;
            $heads[] = [
                'head' => ['id' => $head->ulid, 'name' => $head->name, 'kind' => $head->kind->value, 'is_optional' => $head->is_optional, 'is_pro_rated' => $head->is_pro_rated, 'archived' => $head->archived_at !== null, 'priority' => $head->allocation_priority],
                'total' => self::sum($items),
                'items' => $items->map(fn (FeeStructureItem $i) => [
                    'id' => $i->ulid, 'label' => $i->label, 'period_start' => $i->period_start->toDateString(), 'period_end' => $i->period_end->toDateString(),
                    'due_on' => $i->due_on->toDateString(), 'amount' => $i->amount,
                ])->values()->all(),
            ];
        }
        usort($heads, fn (array $a, array $b) => [$a['head']['priority'], $a['head']['name']] <=> [$b['head']['priority'], $b['head']['name']]);

        $year = $structure->academicYear;

        return response()->json([
            'data' => [
                ...$this->summary($structure, $lookups, $waiting),
                'year' => ['id' => $year->ulid, 'name' => $year->name, 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString(), 'closed' => $year->isClosed()],
                'replaced_by' => $replacedBy === null ? null : ['id' => $replacedBy->ulid, 'name' => $replacedBy->name],
                'heads' => $heads,
            ],
            'meta' => [
                'years' => AcademicYear::query()->orderByDesc('starts_on')->get()->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'closed' => $y->isClosed(), 'current' => $y->is_current])->values()->all(),
                'schedules' => array_map(fn (InstallmentSchedule $s) => $s->value, InstallmentSchedule::cases()),
                'fee_heads' => FeeHead::query()->active()->whereIn('kind', [FeeHeadKind::Recurring->value, FeeHeadKind::OneTime->value, FeeHeadKind::Deposit->value])
                    ->orderBy('allocation_priority')->orderBy('name')->get()->map(fn (FeeHead $h) => ['id' => $h->ulid, 'name' => $h->name, 'kind' => $h->kind->value, 'is_optional' => $h->is_optional])->all(),
                ...$this->choices($lookups),
            ],
        ]);
    }

    /**
     * @param  array{classes: Collection<int, SchoolClass>, streams: Collection<int, Stream>}  $lookups
     * @param  array<int, true>  $waiting
     * @return array<string, mixed>
     */
    private function summary(FeeStructure $s, array $lookups, array $waiting): array
    {
        $to = $s->applies_to;
        $compulsory = $s->items->filter(fn (FeeStructureItem $i) => ! $i->head->is_optional);

        return [
            'id' => $s->ulid,
            'name' => $s->name,
            'status' => $s->status === FeeStructureStatus::Approved ? 'approved' : (isset($waiting[$s->id]) ? 'waiting' : 'draft'),
            'archived' => $s->archived_at !== null,
            'approved_at' => $s->approved_at?->toIso8601String(),
            'replaces' => $s->replaces === null ? null : ['id' => $s->replaces->ulid, 'name' => $s->replaces->name],
            'applies_to' => [
                'classes' => collect($to['classes'])->map(fn (int $id) => $lookups['classes']->get($id))->filter()->map(fn (SchoolClass $c) => ['id' => $c->ulid, 'name' => $c->name])->values()->all(),
                'streams' => collect($to['streams'])->map(fn (int $id) => $lookups['streams']->get($id))->filter()->map(fn (Stream $st) => ['id' => $st->ulid, 'name' => $st->name])->values()->all(),
                'mediums' => $to['mediums'],
                'admission' => $to['admission'],
                'rte' => $to['rte'],
            ],
            'heads_count' => $s->items->pluck('fee_head_id')->unique()->count(),
            'total' => self::sum($compulsory),
            'optional_total' => self::sum($s->items->diff($compulsory)),
        ];
    }

    /** @param  Collection<int, FeeStructureItem>  $items */
    private static function sum(Collection $items): string
    {
        return (string) $items->reduce(fn (BigDecimal $sum, FeeStructureItem $i) => $sum->plus($i->amount), BigDecimal::zero())->toScale(2);
    }

    /**
     * @param  Collection<int, FeeStructure>  $structures
     * @return array<int, true>
     */
    private function waiting(Collection $structures): array
    {
        $ids = ApprovalRequest::query()->where('subject_type', (new FeeStructure)->getMorphClass())->whereIn('subject_id', $structures->pluck('id'))->where('status', 'pending')->pluck('subject_id');

        return array_fill_keys($ids->map(fn ($id) => (int) $id)->all(), true);
    }

    /** @return array{classes: Collection<int, SchoolClass>, streams: Collection<int, Stream>} */
    private function lookups(): array
    {
        return [
            'classes' => SchoolClass::query()->orderBy('level')->get()->keyBy('id'),
            'streams' => Stream::query()->orderBy('name')->get()->keyBy('id'),
        ];
    }

    /**
     * @param  array{classes: Collection<int, SchoolClass>, streams: Collection<int, Stream>}  $lookups
     * @return array<string, mixed>
     */
    private function choices(array $lookups): array
    {
        return [
            'classes' => $lookups['classes']->whereNull('archived_at')->map(fn (SchoolClass $c) => ['id' => $c->ulid, 'name' => $c->name])->values()->all(),
            'streams' => $lookups['streams']->whereNull('archived_at')->map(fn (Stream $s) => ['id' => $s->ulid, 'name' => $s->name])->values()->all(),
            'mediums' => Section::query()->distinct()->orderBy('medium')->pluck('medium')->values()->all(),
        ];
    }
}
