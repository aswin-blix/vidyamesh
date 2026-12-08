<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Actions\SaveLateFeeRule;
use App\Modules\Fees\Demands\LateFeeAssessment;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Http\Requests\AssessLateFeesRequest;
use App\Modules\Fees\Http\Requests\SaveLateFeeRuleRequest;
use App\Modules\Fees\Models\FeeHead;
use App\Modules\Fees\Models\LateFeeRule;
use App\Modules\Fees\Support\LateFees;
use App\Modules\SchoolSetup\Models\AcademicYear;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Fees → Late fee rules (decision 114): a year's rules, each with what a payment so many days late
 * would cost under it, worked out by the same calculator the ledger will use.
 */
class LateFeeRuleController
{
    /** The days late the examples show, with the first day after the grace days. */
    private const EXAMPLE_DAYS = [15, 30, 60, 90];

    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $years->firstWhere('ulid', (string) $request->query('year')) ?? $years->firstWhere('is_current', true) ?? $years->first();

        return $this->page($year, $years);
    }

    public function store(SaveLateFeeRuleRequest $request, SaveLateFeeRule $save): JsonResponse
    {
        /** @var array{academic_year: string, name: string, heads: list<string>, mode: string, fine_head: string} $input */
        $input = $request->validated();
        $rule = $save->save(null, $input);

        return $this->page($rule->academicYear)->setStatusCode(201);
    }

    public function update(SaveLateFeeRuleRequest $request, string $rule, SaveLateFeeRule $save): JsonResponse
    {
        /** @var array{name: string, heads: list<string>, mode: string, fine_head: string} $input */
        $input = $request->validated();

        return $this->page($save->save($this->rule($rule), $input)->academicYear);
    }

    public function archive(string $rule, SaveLateFeeRule $save): JsonResponse
    {
        return $this->page($save->archive($this->rule($rule))->academicYear);
    }

    public function restore(string $rule, SaveLateFeeRule $save): JsonResponse
    {
        return $this->page($save->restore($this->rule($rule))->academicYear);
    }

    /** Charges the late fees of the year's overdue installments as they stand today (decision 117). */
    public function assess(AssessLateFeesRequest $request, LateFeeAssessment $assessment): JsonResponse
    {
        $year = AcademicYear::query()->where('ulid', (string) $request->validated('year'))->firstOrFail();
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['year' => __('fees.year_closed', ['year' => $year->name])]);
        }
        if (! LateFeeRule::query()->active()->where('academic_year_id', $year->id)->exists()) {
            throw ValidationException::withMessages(['year' => __('fees.late_fee_no_rules')]);
        }
        $done = $assessment->run($year);
        /** @var array<string, mixed> $page */
        $page = $this->page($year)->getData(true);

        return response()->json([...$page, 'assessed' => $done]);
    }

    /** @param  Collection<int, AcademicYear>|null  $years */
    private function page(?AcademicYear $year, $years = null): JsonResponse
    {
        $years ??= AcademicYear::query()->orderByDesc('starts_on')->get();
        $heads = FeeHead::query()->orderBy('allocation_priority')->orderBy('name')->get();
        $rules = $year === null ? collect() : LateFeeRule::query()->where('academic_year_id', $year->id)->get()
            ->sortBy([fn (LateFeeRule $a, LateFeeRule $b) => [$a->archived_at !== null, $a->name] <=> [$b->archived_at !== null, $b->name]])->values();

        return response()->json([
            'data' => $rules->map(fn (LateFeeRule $r) => [
                'id' => $r->ulid,
                'name' => $r->name,
                'heads' => $heads->whereIn('id', $r->heads)->map(fn (FeeHead $h) => ['id' => $h->ulid, 'name' => $h->name])->values()->all(),
                'mode' => $r->mode->value,
                'amount' => $r->amount === null ? null : (string) $r->amount,
                'slabs' => $r->slabs,
                'grace_days' => $r->grace_days,
                'cap_amount' => $r->cap_amount === null ? null : (string) $r->cap_amount,
                'fine_head' => ['id' => $heads->firstWhere('id', $r->fee_head_id)?->ulid, 'name' => $heads->firstWhere('id', $r->fee_head_id)?->name],
                'archived' => $r->archived_at !== null,
                'examples' => collect([$r->grace_days + 1, ...self::EXAMPLE_DAYS])->unique()->sort()->values()
                    ->map(fn (int $days) => ['days' => $days, 'amount' => LateFees::amount($r, $days)])->all(),
            ])->values()->all(),
            'meta' => [
                'year' => $year?->ulid,
                'years' => $years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'closed' => $y->isClosed()])->values()->all(),
                'heads' => $heads->whereNull('archived_at')->filter(fn (FeeHead $h) => in_array($h->kind, [FeeHeadKind::Recurring, FeeHeadKind::OneTime], true))
                    ->map(fn (FeeHead $h) => ['id' => $h->ulid, 'name' => $h->name])->values()->all(),
                'fine_heads' => $heads->whereNull('archived_at')->filter(fn (FeeHead $h) => $h->kind === FeeHeadKind::Fine)
                    ->map(fn (FeeHead $h) => ['id' => $h->ulid, 'name' => $h->name])->values()->all(),
            ],
        ]);
    }

    private function rule(string $ulid): LateFeeRule
    {
        return LateFeeRule::query()->with('academicYear')->where('ulid', $ulid)->firstOrFail();
    }
}
