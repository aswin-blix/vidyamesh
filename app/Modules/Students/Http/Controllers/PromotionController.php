<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Actions\PromoteStudents;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Http\Requests\PromoteRequest;
use App\Modules\Students\Http\Requests\UndoPromotionRequest;
use App\Modules\Students\Models\PromotionBatch;
use App\Modules\Students\Models\PromotionDecision;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * The year-end rollover (decision 108): the year's sections and how far each is promoted, the
 * next year's set-up, a section's students with what each goes to, and taking a batch back.
 */
class PromotionController
{
    public function __construct(private readonly PromoteStudents $promote) {}

    /** The current year (or `?year=`), its next year, and each section: waiting, promoted, kept back, passed out, left. */
    public function index(Request $request): JsonResponse
    {
        $years = AcademicYear::query()->orderByDesc('starts_on')->get();
        $year = $request->filled('year')
            ? ($years->firstWhere('ulid', (string) $request->query('year')) ?? abort(404))
            : ($years->firstWhere('is_current', true) ?? $years->first());
        if ($year === null) {
            return response()->json(['data' => null]);
        }
        $next = PromoteStudents::nextYear($year);
        $counts = StudentEnrollment::query()->where('academic_year_id', $year->id)->get(['section_id', 'status'])
            ->groupBy('section_id')->map(fn ($rows) => $rows->countBy(fn (StudentEnrollment $e) => $e->status->value));

        $sections = Section::query()->with(Section::WITH)->where('academic_year_id', $year->id)->get()
            ->filter(fn (Section $s) => $s->archived_at === null || $counts->has($s->id))
            ->sort(fn (Section $a, Section $b) => [$a->schoolClass->level, $a->label()] <=> [$b->schoolClass->level, $b->label()])->values()
            ->map(function (Section $s) use ($counts) {
                $c = $counts->get($s->id, collect());

                return [
                    'id' => $s->ulid,
                    'label' => $s->label(),
                    'waiting' => $c->get('enrolled', 0),
                    'promoted' => $c->get('promoted', 0),
                    'detained' => $c->get('detained', 0),
                    'completed' => $c->get('completed', 0),
                    'left' => $c->get('withdrawn', 0) + $c->get('transferred_out', 0),
                ];
            })->all();

        return response()->json(['data' => [
            'year' => $this->year($year),
            'next_year' => $next === null ? null : [
                ...$this->year($next),
                // What is set up in the next year so far: copied from this one, or added there.
                'sections' => Section::query()->where('academic_year_id', $next->id)->whereNull('archived_at')->count(),
                'class_subjects' => ClassSubject::query()->where('academic_year_id', $next->id)->whereNull('archived_at')->count(),
                'batches' => Batch::query()->where('academic_year_id', $next->id)->whereNull('archived_at')->count(),
            ],
            'sections' => $sections,
            // The years not closed, to look at another one's promotion.
            'years' => $years->reject(fn (AcademicYear $y) => $y->isClosed())->map(fn (AcademicYear $y) => ['id' => $y->ulid, 'name' => $y->name])->values()->all(),
        ]]);
    }

    public function section(string $section): JsonResponse
    {
        return response()->json(['data' => $this->presentSection($this->find($section))]);
    }

    public function apply(PromoteRequest $request, string $section): JsonResponse
    {
        $found = $this->find($section);
        /** @var list<array{enrollment: string, decision: string, section?: ?string}> $decisions */
        $decisions = array_values((array) $request->validated('decisions'));
        $batch = $this->promote->apply($found, $decisions, (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->presentSection($found), 'meta' => ['done' => $batch->decisions()->count()]]);
    }

    public function undo(UndoPromotionRequest $request, string $batch): JsonResponse
    {
        $found = PromotionBatch::query()->where('ulid', $batch)->firstOrFail();
        $this->promote->undo($found, trim((string) $request->validated('reason')), (int) $request->user()?->getAuthIdentifier());

        return response()->json(['data' => $this->presentSection(Section::query()->with(Section::WITH)->findOrFail($found->section_id))]);
    }

    private function find(string $ulid): Section
    {
        return Section::query()->with(Section::WITH)->where('ulid', $ulid)->firstOrFail();
    }

    /** @return array<string, mixed> */
    private function year(AcademicYear $year): array
    {
        return ['id' => $year->ulid, 'name' => $year->name, 'status' => $year->status->value, 'is_current' => $year->is_current, 'starts_on' => $year->starts_on->toDateString()];
    }

    /** @return array<string, mixed> */
    private function presentSection(Section $section): array
    {
        $year = $section->academicYear;
        $next = PromoteStudents::nextYear($year);
        $nextClass = PromoteStudents::nextClass($section->schoolClass);
        $promoteTo = $next === null || $nextClass === null ? collect() : PromoteStudents::sectionsOf($next, $nextClass->id);
        $keepIn = $next === null ? collect() : PromoteStudents::sectionsOf($next, $section->school_class_id);
        $likely = $nextClass === null ? null : PromoteStudents::likelySection($section, $promoteTo);
        $option = fn (Section $s) => ['id' => $s->ulid, 'label' => $s->label()];

        $students = StudentEnrollment::query()->with('student')->where('section_id', $section->id)->whereIn('status', EnrollmentStatus::inClass())->get()
            ->sortBy(fn (StudentEnrollment $e) => sprintf('%04d %s', $e->roll_no ?? 9999, mb_strtolower($e->student->full_name)))->values();
        $wentTo = StudentEnrollment::query()->with(['section.schoolClass', 'section.stream'])->whereIn('id', $students->pluck('promoted_to_enrollment_id')->filter())->get()->keyBy('id');

        $batches = PromotionBatch::query()->with('decisions')->where('section_id', $section->id)->orderByDesc('id')->get();

        return [
            'section' => ['id' => $section->ulid, 'label' => $section->label(), 'class' => $section->schoolClass->name],
            'year' => $this->year($year),
            'next_year' => $next === null ? null : $this->year($next),
            'next_class' => $nextClass?->name,
            'options' => ['promote' => $promoteTo->map($option)->all(), 'detain' => $keepIn->map($option)->all()],
            'students' => $students->map(fn (StudentEnrollment $e) => [
                'id' => $e->ulid,
                'student' => ['id' => $e->student->ulid, 'name' => $e->student->full_name, 'admission_no' => $e->student->admission_no],
                'roll_no' => $e->roll_no,
                'status' => $e->status->value,
                // What happens unless someone chooses otherwise: up to the next class, or passed out of the last.
                'proposal' => $nextClass === null ? ['decision' => 'complete', 'section' => null] : ['decision' => 'promote', 'section' => $likely?->ulid],
                'went_to' => $e->promoted_to_enrollment_id === null ? null : $wentTo->get($e->promoted_to_enrollment_id)?->section->label(),
            ])->all(),
            'batches' => $batches->map(fn (PromotionBatch $b) => [
                'id' => $b->ulid,
                'done_at' => $b->created_at->toIso8601String(),
                'counts' => $b->decisions->countBy(fn (PromotionDecision $d) => $d->decision)->all(),
                'undone_at' => $b->undone_at?->toIso8601String(),
                'undo_reason' => $b->undo_reason,
                'may_undo' => $b->undone_at === null && ! $this->promote->inUse($b),
            ])->all(),
        ];
    }
}
