<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\Students\Actions\ChangeBatchMembers;
use App\Modules\Students\Actions\ChangeSection;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\RollRule;
use App\Modules\Students\Http\Requests\BatchMembersRequest;
use App\Modules\Students\Http\Requests\NumberRollRequest;
use App\Modules\Students\Http\Requests\SectionChoicesRequest;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The year's class lists (decision 92): each section's students with roll numbers, houses and
 * subject choices, and each batch's members.
 */
class ClassListController
{
    /** The year's sections and batches, with how much of each is done (the current year unless `?year=`). */
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->query('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());
        if ($year === null) {
            return response()->json(['data' => null]);
        }

        $enrollments = StudentEnrollment::query()->with('choices')->where('academic_year_id', $year->id)
            ->whereIn('status', EnrollmentStatus::inClass())->get()->groupBy('section_id');
        $members = BatchStudent::query()->whereHas('batch', fn ($q) => $q->where('academic_year_id', $year->id))
            ->get(['batch_id'])->countBy('batch_id')->all();
        $schemes = [];

        $sections = Section::query()->with(['schoolClass', 'stream'])->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->sortBy(fn (Section $s) => sprintf('%04d %s %s', $s->schoolClass->level + 100, $s->stream?->name, $s->name), SORT_NATURAL | SORT_FLAG_CASE)
            ->values()->map(function (Section $s) use ($enrollments, &$schemes) {
                $students = $enrollments->get($s->id, collect());
                $scheme = $schemes["{$s->school_class_id}:{$s->stream_id}"] ??= SubjectScheme::of($s->academic_year_id, $s->school_class_id, $s->stream_id);
                $keys = array_keys($scheme->groups);

                return [
                    'id' => $s->ulid,
                    'label' => $s->label(),
                    'students' => $students->count(),
                    'with_roll' => $students->whereNotNull('roll_no')->count(),
                    'with_house' => $students->whereNotNull('house_id')->count(),
                    'groups' => count($keys),
                    'with_choices' => $keys === [] ? null : $students->filter(
                        fn (StudentEnrollment $e) => array_diff($keys, $e->choices->pluck('group_key')->all()) === []
                    )->count(),
                ];
            })->all();

        $batches = Batch::query()->with('subject')->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()
            ->map(fn (Batch $b) => [
                'id' => $b->ulid, 'name' => $b->name, 'kind' => $b->kind->value,
                'subject' => $b->isForSubject() ? $b->subject?->name : null, 'members' => $members[$b->id] ?? 0,
            ])->all();

        return response()->json(['data' => [
            'year' => ['id' => $year->ulid, 'name' => $year->name, 'open' => ! $year->isClosed()],
            'sections' => $sections,
            'batches' => $batches,
        ]]);
    }

    public function section(string $section, ChangeSection $change): JsonResponse
    {
        return response()->json($this->presentSection($this->findSection($section), $change));
    }

    public function numberRoll(NumberRollRequest $request, string $section, ChangeSection $change): JsonResponse
    {
        $found = $this->findSection($section);
        $changed = $change->numberRoll($found, RollRule::from((string) $request->validated('rule')), $this->userId($request));

        return response()->json($this->presentSection($found, $change, ['changed' => $changed]));
    }

    public function fillHouses(Request $request, string $section, ChangeSection $change): JsonResponse
    {
        $found = $this->findSection($section);
        $given = $change->fillHouses($found, $this->userId($request));

        return response()->json($this->presentSection($found, $change, ['changed' => $given]));
    }

    public function saveChoices(SectionChoicesRequest $request, string $section, ChangeSection $change): JsonResponse
    {
        $found = $this->findSection($section);
        /** @var array<string, array<string, ?string>> $choices */
        $choices = $request->validated('choices');
        $change->saveChoices($found, $choices, $this->userId($request));

        return response()->json($this->presentSection($found, $change));
    }

    public function batch(string $batch): JsonResponse
    {
        return response()->json($this->presentBatch($this->findBatch($batch)));
    }

    public function addMembers(BatchMembersRequest $request, string $batch, ChangeBatchMembers $change): JsonResponse
    {
        $found = $this->findBatch($batch);
        /** @var list<string> $students */
        $students = array_values((array) $request->validated('students'));
        $added = $change->add($found, $students, $this->userId($request));

        return response()->json($this->presentBatch($found, ['added' => $added]));
    }

    public function addTakers(Request $request, string $batch, ChangeBatchMembers $change): JsonResponse
    {
        $found = $this->findBatch($batch);
        $added = $change->addTakers($found, $this->userId($request));

        return response()->json($this->presentBatch($found, ['added' => $added]));
    }

    public function removeMember(Request $request, string $batch, string $enrollment, ChangeBatchMembers $change): JsonResponse
    {
        $found = $this->findBatch($batch);
        $change->remove($found, $enrollment, $this->userId($request));

        return response()->json($this->presentBatch($found));
    }

    private function findSection(string $ulid): Section
    {
        return Section::query()->with(['academicYear', 'schoolClass', 'stream'])->where('ulid', $ulid)->firstOrFail();
    }

    private function findBatch(string $ulid): Batch
    {
        return Batch::query()->with(['academicYear', 'subject'])->where('ulid', $ulid)->firstOrFail();
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /**
     * @param  array<string, int>  $extra
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function presentSection(Section $section, ChangeSection $change, array $extra = []): array
    {
        $scheme = SubjectScheme::of($section->academic_year_id, $section->school_class_id, $section->stream_id);
        $subject = fn (Subject $s) => ['id' => $s->ulid, 'name' => $s->name];
        $students = $change->inClass($section);
        $students->load('choices.subject');
        // By roll number, then those without one by name.
        $ordered = $change->ordered($students, RollRule::Name)
            ->sortBy(fn (StudentEnrollment $e) => $e->roll_no ?? 1000)->values();

        return [
            'data' => [
                'id' => $section->ulid,
                'label' => $section->label(),
                'year' => ['id' => $section->academicYear->ulid, 'name' => $section->academicYear->name, 'open' => ! $section->academicYear->isClosed()],
                'subjects' => array_map($subject, $scheme->common),
                'groups' => array_map(fn (string $key, array $group) => [
                    'key' => $key, 'name' => $group['name'], 'subjects' => array_map($subject, $group['subjects']),
                ], array_keys($scheme->groups), $scheme->groups),
                'students' => $ordered->map(fn (StudentEnrollment $e) => [
                    'id' => $e->ulid,
                    'student' => ['id' => $e->student->ulid, 'name' => $e->student->full_name, 'admission_no' => $e->student->admission_no, 'gender' => $e->student->gender->value],
                    'roll_no' => $e->roll_no,
                    // Promoted, kept back or passed out at the year's end: kept as it was, no longer changed (decision 108).
                    'status' => $e->status->value,
                    'house' => $e->house === null ? null : ['id' => $e->house->ulid, 'name' => $e->house->name, 'colour' => $e->house->colour],
                    'choices' => (object) $e->choices->mapWithKeys(fn ($c) => [$c->group_key => $c->subject->ulid])->all(),
                ])->all(),
            ],
            'meta' => [
                ...$extra,
                'houses' => House::query()->whereNull('archived_at')->count(),
            ],
        ];
    }

    /**
     * @param  array<string, int>  $extra
     * @return array{data: array<string, mixed>, meta: array<string, mixed>}
     */
    private function presentBatch(Batch $batch, array $extra = []): array
    {
        $members = BatchStudent::query()->with(['enrollment.student', 'enrollment.section.schoolClass', 'enrollment.section.stream'])
            ->where('batch_id', $batch->id)->get()
            ->sort(fn (BatchStudent $a, BatchStudent $b) => [$a->enrollment->section->schoolClass->level, $a->enrollment->section->label(), $a->enrollment->roll_no ?? 1000, mb_strtolower($a->enrollment->student->full_name)]
                <=> [$b->enrollment->section->schoolClass->level, $b->enrollment->section->label(), $b->enrollment->roll_no ?? 1000, mb_strtolower($b->enrollment->student->full_name)])
            ->values();

        return [
            'data' => [
                'id' => $batch->ulid,
                'name' => $batch->name,
                'kind' => $batch->kind->value,
                'subject' => $batch->isForSubject() ? $batch->subject?->name : null,
                'subject_id' => $batch->isForSubject() ? $batch->subject?->ulid : null,
                'year' => ['id' => $batch->academicYear->ulid, 'name' => $batch->academicYear->name],
                'open' => ! $batch->academicYear->isClosed() && $batch->archived_at === null,
                'members' => $members->map(fn (BatchStudent $m) => [
                    'id' => $m->enrollment->ulid,
                    'student' => ['id' => $m->enrollment->student->ulid, 'name' => $m->enrollment->student->full_name, 'admission_no' => $m->enrollment->student->admission_no],
                    'section' => $m->enrollment->section->label(),
                    'roll_no' => $m->enrollment->roll_no,
                ])->all(),
            ],
            'meta' => [
                ...$extra,
                'sections' => Section::query()->with(['schoolClass', 'stream'])->where('academic_year_id', $batch->academic_year_id)->whereNull('archived_at')->get()
                    ->sortBy(fn (Section $s) => sprintf('%04d %s %s', $s->schoolClass->level + 100, $s->stream?->name, $s->name), SORT_NATURAL | SORT_FLAG_CASE)
                    ->values()->map(fn (Section $s) => ['id' => $s->ulid, 'label' => $s->label()])->all(),
            ],
        ];
    }
}
