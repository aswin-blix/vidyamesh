<?php

namespace App\Modules\Staff\Http\Controllers;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Staff\Actions\SaveAllocations;
use App\Modules\Staff\Enums\AllocationKind;
use App\Modules\Staff\Enums\StaffType;
use App\Modules\Staff\Http\Requests\SectionAllocationRequest;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAllocation;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Class teachers and subjects (decision 102): who teaches what in a year, by section and batch,
 * and each teacher's load. The current year unless `?year=`.
 */
class AllocationController
{
    public function index(Request $request): JsonResponse
    {
        $year = $this->year($request);
        if ($year === null) {
            return response()->json(['data' => null]);
        }
        $current = $this->current($year);
        $teacher = fn (?TeachingAllocation $a) => $a === null ? null : ['id' => $a->staff->ulid, 'name' => $a->staff->full_name];

        $sections = Section::query()->with(['schoolClass', 'stream'])->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->sortBy(fn (Section $s) => sprintf('%04d %s %s', $s->schoolClass->level + 100, $s->stream?->name, $s->name), SORT_NATURAL | SORT_FLAG_CASE)->values();
        $batches = Batch::query()->with('subject')->where('academic_year_id', $year->id)->whereNull('archived_at')->orderBy('name')->get();

        return response()->json(['data' => [
            'year' => $this->yearRow($year),
            'years' => AcademicYear::query()->orderByDesc('starts_on')->get()->map(fn (AcademicYear $y) => $this->yearRow($y))->all(),
            'sections' => $sections->map(fn (Section $s) => [
                'id' => $s->ulid,
                'label' => $s->label(),
                'class' => ['id' => $s->schoolClass->ulid, 'name' => $s->schoolClass->name],
                'class_teacher' => $teacher($current->first(fn (TeachingAllocation $a) => $a->kind === AllocationKind::ClassTeacher && $a->section_id === $s->id)),
                'subjects' => SaveAllocations::subjectsOf($s)->map(fn (ClassSubject $c) => [
                    'id' => $c->subject->ulid,
                    'name' => $c->subject->name,
                    'code' => $c->subject->code,
                    'group' => $c->elective_group,
                    'periods' => $c->periods_per_week,
                    'teacher' => $teacher($current->first(fn (TeachingAllocation $a) => $a->kind === AllocationKind::Subject && $a->section_id === $s->id && $a->subject_id === $c->subject_id)),
                ])->all(),
            ])->all(),
            'batches' => $batches->map(fn (Batch $b) => [
                'id' => $b->ulid, 'name' => $b->name, 'kind' => $b->kind->value, 'subject' => $b->subject?->name,
                'teacher' => $teacher($current->first(fn (TeachingAllocation $a) => $a->kind === AllocationKind::Batch && $a->batch_id === $b->id)),
            ])->all(),
            'teachers' => Staff::query()->working()->where('staff_type', StaffType::Teaching->value)->with(['designation', 'department'])->orderBy('full_name')->get()
                ->map(fn (Staff $t) => ['id' => $t->ulid, 'name' => $t->full_name, 'designation' => $t->designation?->name, 'department' => $t->department?->name])->all(),
        ]]);
    }

    public function section(SectionAllocationRequest $request, string $section, SaveAllocations $save): JsonResponse
    {
        $found = Section::query()->where('ulid', $section)->firstOrFail();
        /** @var array<string, ?string> $subjects */
        $subjects = (array) $request->validated('subjects', []);
        $save->section($found, $request->has('class_teacher'), $request->validated('class_teacher'), $subjects, $this->userId($request));

        return $this->index($request->merge(['year' => $found->academicYear->ulid]));
    }

    public function batch(Request $request, string $batch, SaveAllocations $save): JsonResponse
    {
        $teacher = $request->input('teacher');
        if ($teacher !== null && (! is_string($teacher) || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/i', $teacher) !== 1)) {
            throw ValidationException::withMessages(['teacher' => __('staff.allocation.teacher_unknown')]);
        }
        $found = Batch::query()->with('academicYear')->where('ulid', $batch)->firstOrFail();
        $save->batch($found, $teacher, $this->userId($request));

        return $this->index($request->merge(['year' => $found->academicYear->ulid]));
    }

    /** Copies another year's teachers into this one where nobody is given yet. `meta.given` counts them. */
    public function copy(Request $request, SaveAllocations $save): JsonResponse
    {
        $to = AcademicYear::query()->where('ulid', (string) $request->input('to'))->first();
        $from = AcademicYear::query()->where('ulid', (string) $request->input('from'))->first();
        if ($to === null || $from === null) {
            throw ValidationException::withMessages(['from' => __('staff.allocation.year_unknown')]);
        }
        $given = $save->copy($from, $to, $this->userId($request));
        $response = $this->index($request->merge(['year' => $to->ulid]));

        return response()->json([...$response->getData(true), 'meta' => ['given' => $given]]);
    }

    /**
     * Each working teacher's load in the year: class teacher of, subjects by section with periods
     * a week where the class's list gives them, batches. `?staff=` for one of them.
     */
    public function workload(Request $request): JsonResponse
    {
        $year = $this->year($request);
        if ($year === null) {
            return response()->json(['data' => []]);
        }
        $current = $this->current($year)->groupBy('staff_id');
        $periods = ClassSubject::query()->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->mapWithKeys(fn (ClassSubject $c) => ["{$c->school_class_id}|{$c->stream_id}|{$c->subject_id}" => $c->periods_per_week]);
        $teachers = Staff::query()->working()->where('staff_type', StaffType::Teaching->value)->with('designation')
            ->when($request->filled('staff'), fn ($q) => $q->where('ulid', (string) $request->query('staff')))->orderBy('full_name')->get();

        return response()->json(['data' => $teachers->map(function (Staff $t) use ($current, $periods) {
            /** @var Collection<int, TeachingAllocation> $mine */
            $mine = $current->get($t->id) ?? new Collection;
            $subjects = $mine->where('kind', AllocationKind::Subject)->map(function (TeachingAllocation $a) use ($periods) {
                $section = $a->section;
                $count = $periods["{$section?->school_class_id}||{$a->subject_id}"] ?? $periods["{$section?->school_class_id}|{$section?->stream_id}|{$a->subject_id}"] ?? null;

                return ['subject' => $a->subject?->name, 'section' => $section?->label(), 'periods' => $count];
            })->sortBy(fn (array $s) => [$s['subject'], $s['section']])->values();

            return [
                'staff' => ['id' => $t->ulid, 'name' => $t->full_name, 'designation' => $t->designation?->name],
                'class_teacher_of' => $mine->where('kind', AllocationKind::ClassTeacher)->map(fn (TeachingAllocation $a) => $a->section?->label())->values()->all(),
                'subjects' => $subjects->all(),
                'batches' => $mine->where('kind', AllocationKind::Batch)->map(fn (TeachingAllocation $a) => $a->batch?->name)->values()->all(),
                'periods' => $subjects->sum(fn (array $s) => $s['periods'] ?? 0),
                // Some subjects have no periods a week on the class's list: the total is then a floor.
                'periods_unknown' => $subjects->contains(fn (array $s) => $s['periods'] === null),
            ];
        })->all()]);
    }

    /** @return Collection<int, TeachingAllocation> */
    private function current(AcademicYear $year): Collection
    {
        return TeachingAllocation::query()->current()->where('academic_year_id', $year->id)
            ->with(['staff', 'subject', 'batch', 'section.schoolClass', 'section.stream'])->get();
    }

    private function year(Request $request): ?AcademicYear
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();

        return $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->input('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());
    }

    /** @return array{id: string, name: string, open: bool, is_current: bool} */
    private function yearRow(AcademicYear $y): array
    {
        return ['id' => $y->ulid, 'name' => $y->name, 'open' => ! $y->isClosed(), 'is_current' => $y->is_current];
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }
}
