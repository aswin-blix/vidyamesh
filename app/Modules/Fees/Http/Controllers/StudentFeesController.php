<?php

namespace App\Modules\Fees\Http\Controllers;

use App\Modules\Fees\Actions\SaveFeeOption;
use App\Modules\Fees\Http\Requests\SaveFeeOptionRequest;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use App\Modules\Fees\Plans\EnrollmentFacts;
use App\Modules\Fees\Plans\PlanCharges;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Database\Eloquent\Collection as Rows;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Fees → Students' fees (decision 113): a section's students with the fee structures that apply
 * to them and what they pay in the year, and one student's installments, worked out from their
 * plans, with the optional fee heads they take.
 */
class StudentFeesController
{
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $years->firstWhere('ulid', (string) $request->query('year')) ?? $years->firstWhere('is_current', true) ?? $years->first();
        $sections = $year === null ? collect() : Section::query()->with(['schoolClass', 'stream'])->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->sortBy([fn (Section $a, Section $b) => [$a->schoolClass->level, $a->stream?->name, $a->name] <=> [$b->schoolClass->level, $b->stream?->name, $b->name]])->values();
        $section = $sections->firstWhere('ulid', (string) $request->query('section'));

        $rows = [];
        if ($year !== null && $section !== null) {
            $enrollments = StudentEnrollment::query()->with('student')->where('section_id', $section->id)->get()
                ->sortBy([fn (StudentEnrollment $a, StudentEnrollment $b) => [$a->roll_no ?? PHP_INT_MAX, $a->student->full_name] <=> [$b->roll_no ?? PHP_INT_MAX, $b->student->full_name]]);
            $ids = array_values($enrollments->pluck('id')->map(fn ($id) => (int) $id)->all());
            $facts = EnrollmentFacts::load($year, $ids);
            $plans = $this->plans($ids);
            $options = StudentFeeOption::query()->whereIn('student_enrollment_id', $ids)->get()->groupBy('student_enrollment_id');

            foreach ($enrollments as $enrollment) {
                $mine = $plans->get($enrollment->id, new Rows);
                $fact = $facts->get($enrollment->id);
                $lines = $fact === null ? [] : PlanCharges::lines($fact, $mine, $options->get($enrollment->id, collect()));
                $rows[] = [
                    'id' => $enrollment->ulid,
                    'student' => ['name' => $enrollment->student->full_name, 'admission_no' => $enrollment->student->admission_no],
                    'roll_no' => $enrollment->roll_no,
                    'status' => $enrollment->status->value,
                    'left_on' => $enrollment->left_on?->toDateString(),
                    'structures' => $mine->reject(fn (StudentFeePlan $p) => $p->isVoid())->map(fn (StudentFeePlan $p) => $p->structure->name)->unique()->values()->all(),
                    'total' => PlanCharges::total($lines),
                ];
            }
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'year' => $year?->ulid,
                'years' => $years->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name, 'closed' => $y->isClosed()])->values()->all(),
                'section' => $section?->ulid,
                'sections' => $sections->map(fn (Section $s) => ['id' => $s->ulid, 'label' => $s->label()])->all(),
            ],
        ]);
    }

    public function show(string $enrollment): JsonResponse
    {
        return $this->detail($this->enrollment($enrollment));
    }

    public function saveOption(SaveFeeOptionRequest $request, string $enrollment, SaveFeeOption $save): JsonResponse
    {
        $model = $this->enrollment($enrollment);
        /** @var array{head: string, starts_on: string, ends_on?: ?string} $input */
        $input = $request->validated();
        $save->save($model, $input);

        return $this->detail($model);
    }

    private function enrollment(string $ulid): StudentEnrollment
    {
        return StudentEnrollment::query()->with(['student', 'academicYear', 'section.schoolClass', 'section.stream'])->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @param  list<int>  $ids
     * @return Collection<array-key, Rows<int, StudentFeePlan>>
     */
    private function plans(array $ids): Collection
    {
        return StudentFeePlan::query()->with(['structure.items.head'])->whereIn('student_enrollment_id', $ids)->orderBy('starts_on')->orderBy('id')->get()->groupBy('student_enrollment_id');
    }

    private function detail(StudentEnrollment $enrollment): JsonResponse
    {
        $year = $enrollment->academicYear;
        $facts = EnrollmentFacts::load($year, [$enrollment->id])->get($enrollment->id);
        $plans = $this->plans([$enrollment->id])->get($enrollment->id, new Rows);
        $options = StudentFeeOption::query()->with('head')->where('student_enrollment_id', $enrollment->id)->get();
        $lines = $facts === null ? [] : PlanCharges::lines($facts, $plans, $options);

        // The optional heads of the student's structures, taken or not.
        $offered = $plans->reject(fn (StudentFeePlan $p) => $p->isVoid())->flatMap(fn (StudentFeePlan $p) => $p->structure->items)
            ->map(fn ($item) => $item->head)->filter(fn ($head) => $head->is_optional)->unique('id')->sortBy('sort_order')->values();

        return response()->json(['data' => [
            'id' => $enrollment->ulid,
            'student' => ['id' => $enrollment->student->ulid, 'name' => $enrollment->student->full_name, 'admission_no' => $enrollment->student->admission_no],
            'year' => ['id' => $year->ulid, 'name' => $year->name, 'closed' => $year->isClosed(), 'starts_on' => $year->starts_on->toDateString(), 'ends_on' => $year->ends_on->toDateString()],
            'section' => $enrollment->section->label(),
            'status' => $enrollment->status->value,
            'joined_on' => $facts?->joinedOn->toDateString(),
            'left_on' => $enrollment->left_on?->toDateString(),
            'is_new' => $facts?->isNew,
            'is_rte' => $facts?->isRte,
            'plans' => $plans->map(fn (StudentFeePlan $p) => [
                'id' => $p->ulid,
                'structure' => ['id' => $p->structure->ulid, 'name' => $p->structure->name],
                'basis' => $p->basis->value,
                'starts_on' => $p->starts_on->toDateString(),
                'ends_on' => $p->ends_on?->toDateString(),
                'void' => $p->isVoid(),
            ])->values()->all(),
            'lines' => array_map(fn (array $l) => [
                'id' => $l['item']->ulid,
                'plan' => $l['plan']->ulid,
                'head' => ['id' => $l['item']->head->ulid, 'name' => $l['item']->head->name],
                'label' => $l['item']->label,
                'period_start' => $l['item']->period_start->toDateString(),
                'period_end' => $l['item']->period_end->toDateString(),
                'due_on' => $l['item']->due_on->toDateString(),
                'amount' => (string) $l['item']->amount,
                'charged' => $l['amount'],
                'reason' => $l['reason'],
                'months' => $l['months'],
            ], $lines),
            'total' => PlanCharges::total($lines),
            'options' => $offered->map(function ($head) use ($options) {
                $option = $options->firstWhere('fee_head_id', $head->id);

                return [
                    'head' => ['id' => $head->ulid, 'name' => $head->name],
                    'taken' => $option !== null,
                    'starts_on' => $option?->starts_on->toDateString(),
                    'ends_on' => $option?->ends_on?->toDateString(),
                ];
            })->all(),
        ]]);
    }
}
