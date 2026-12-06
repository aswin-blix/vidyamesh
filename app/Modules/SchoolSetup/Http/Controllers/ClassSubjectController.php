<?php

namespace App\Modules\SchoolSetup\Http\Controllers;

use App\Modules\SchoolSetup\Actions\ApplyCbsePlan;
use App\Modules\SchoolSetup\Actions\CopyClassSubjects;
use App\Modules\SchoolSetup\Actions\SaveClassSubjects;
use App\Modules\SchoolSetup\Http\Requests\CopySectionsRequest;
use App\Modules\SchoolSetup\Http\Requests\SaveClassSubjectsRequest;
use App\Modules\SchoolSetup\Http\YearChoice;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\ClassSubject;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use LogicException;

/**
 * The subjects of each class in a year (decision 85): one entry per class, and per stream of a
 * senior class where it has stream subjects, in class order.
 */
class ClassSubjectController
{
    public function index(Request $request): JsonResponse
    {
        $choice = YearChoice::from($request);
        $rows = $choice->chosen === null ? collect() : ClassSubject::query()->active()->with(ClassSubject::WITH)
            ->where('academic_year_id', $choice->chosen->id)->get();

        $entries = $rows->groupBy(fn (ClassSubject $r) => "{$r->school_class_id}-{$r->stream_id}")
            ->sortBy([
                fn (Collection $a, Collection $b) => $a->first()->schoolClass->level <=> $b->first()->schoolClass->level,
                fn (Collection $a, Collection $b) => strnatcasecmp((string) $a->first()->stream?->name, (string) $b->first()->stream?->name),
            ])
            ->map(fn (Collection $group) => $this->entry($group))->values();

        return response()->json(['data' => $entries->all(), 'meta' => $choice->meta()]);
    }

    public function update(SaveClassSubjectsRequest $request, string $year, SaveClassSubjects $save): JsonResponse
    {
        $rows = $save->handle($this->year($year), $request->validated());

        return response()->json(['data' => $rows->isEmpty() ? null : $this->entry($rows->toBase())]);
    }

    /** The ready-made CBSE plan for each class without a list this year (decision 93). */
    public function cbsePlan(string $year, ApplyCbsePlan $apply): JsonResponse
    {
        return response()->json(['data' => $apply->handle($this->year($year))]);
    }

    public function copy(CopySectionsRequest $request, string $year, CopyClassSubjects $copy): JsonResponse
    {
        return response()->json(['data' => $copy->handle($this->year($year), $this->year((string) $request->validated('from')))]);
    }

    private function year(string $ulid): AcademicYear
    {
        return AcademicYear::query()->where('ulid', $ulid)->firstOrFail();
    }

    /**
     * @param  Collection<int, ClassSubject>  $rows  of one class and stream
     * @return array<string, mixed>
     */
    private function entry(Collection $rows): array
    {
        // Never empty: an entry is made only for a class with subjects.
        $first = $rows->first() ?? throw new LogicException('An entry needs a subject.');

        return [
            'class' => ['id' => $first->schoolClass->ulid, 'name' => $first->schoolClass->name],
            'stream' => $first->stream === null ? null : ['id' => $first->stream->ulid, 'name' => $first->stream->name],
            'subjects' => $rows->sortBy('sort_order')->map(fn (ClassSubject $r) => [
                'id' => $r->ulid,
                'subject' => ['id' => $r->subject->ulid, 'name' => $r->subject->name, 'code' => $r->subject->code, 'kind' => $r->subject->kind->value],
                'elective_group' => $r->elective_group,
                'periods_per_week' => $r->periods_per_week,
            ])->values()->all(),
        ];
    }
}
