<?php

namespace App\Modules\Students\Http\Controllers;

use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\Students\Actions\ChangeEnrollment;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Http\Requests\MoveEnrollmentRequest;
use App\Modules\Students\Http\Requests\UpdateEnrollmentRequest;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\EnrollmentEvent;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * One student's year in full (decision 92): roll number, house, subjects, batches and history,
 * with what each can be changed to.
 */
class EnrollmentController
{
    public function show(string $enrollment, UserDirectory $users): JsonResponse
    {
        return response()->json($this->present($this->find($enrollment), $users));
    }

    public function update(UpdateEnrollmentRequest $request, string $enrollment, ChangeEnrollment $change, UserDirectory $users): JsonResponse
    {
        $saved = $change->update($this->find($enrollment), $request->validated(), $this->userId($request));

        return response()->json($this->present($saved, $users));
    }

    public function move(MoveEnrollmentRequest $request, string $enrollment, ChangeEnrollment $change, UserDirectory $users): JsonResponse
    {
        $data = $request->validated();
        $moved = $change->move($this->find($enrollment), (string) $data['section'], (string) $data['effective_on'], (string) $data['reason'], $this->userId($request));

        return response()->json($this->present($moved, $users));
    }

    private function find(string $ulid): StudentEnrollment
    {
        return StudentEnrollment::query()->where('ulid', $ulid)->firstOrFail();
    }

    private function userId(Request $request): int
    {
        return (int) $request->user()?->getAuthIdentifier();
    }

    /** @return array{data: array<string, mixed>, meta: array<string, mixed>} */
    private function present(StudentEnrollment $enrollment, UserDirectory $users): array
    {
        $enrollment->load(['student', 'academicYear', 'house', 'section.schoolClass', 'section.stream', 'choices.subject', 'batchMemberships.batch.subject', 'events']);
        $scheme = SubjectScheme::forEnrollment($enrollment);
        $chosen = $enrollment->choices->keyBy('group_key');
        $subject = fn (Subject $s) => ['id' => $s->ulid, 'name' => $s->name];
        $names = $users->names(array_values(array_unique(array_map('intval', array_filter($enrollment->events->pluck('changed_by')->all())))));

        return [
            'data' => [
                'id' => $enrollment->ulid,
                'student' => ['id' => $enrollment->student->ulid, 'name' => $enrollment->student->full_name],
                'year' => [
                    'id' => $enrollment->academicYear->ulid, 'name' => $enrollment->academicYear->name, 'open' => ! $enrollment->academicYear->isClosed(),
                    // A move is dated from the day the student joined, within the year.
                    'starts_on' => $enrollment->joined_on->max($enrollment->academicYear->starts_on)->toDateString(),
                    'ends_on' => $enrollment->academicYear->ends_on->toDateString(),
                ],
                'section' => ['id' => $enrollment->section->ulid, 'label' => $enrollment->placement()],
                'status' => $enrollment->status->value,
                'roll_no' => $enrollment->roll_no,
                'house' => $enrollment->house === null ? null : ['id' => $enrollment->house->ulid, 'name' => $enrollment->house->name, 'colour' => $enrollment->house->colour],
                'subjects' => array_map($subject, $scheme->common),
                'groups' => array_map(fn (string $key, array $group) => [
                    'key' => $key,
                    'name' => $group['name'],
                    'chosen' => ($c = $chosen->get($key)) === null ? null : $subject($c->subject),
                ], array_keys($scheme->groups), $scheme->groups),
                'batches' => $enrollment->batchMemberships->sortBy(fn (BatchStudent $m) => $m->batch->name)->values()
                    ->map(fn (BatchStudent $m) => ['id' => $m->batch->ulid, 'name' => $m->batch->name, 'kind' => $m->batch->kind->value])->all(),
                'history' => $enrollment->events->sortByDesc('id')->values()->map(fn (EnrollmentEvent $e) => [
                    'kind' => $e->kind->value,
                    'from' => $e->from_value,
                    'to' => $e->to_value,
                    'effective_on' => $e->effective_on->toDateString(),
                    'reason' => $e->reason,
                    'by' => $e->changed_by === null ? null : ($names[$e->changed_by] ?? null),
                ])->all(),
            ],
            'meta' => [
                'houses' => House::query()->whereNull('archived_at')->get()->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()
                    ->map(fn (House $h) => ['id' => $h->ulid, 'name' => $h->name, 'colour' => $h->colour])->all(),
                'choices' => array_map(fn (string $key, array $group) => [
                    'key' => $key, 'name' => $group['name'], 'subjects' => array_map($subject, $group['subjects']),
                ], array_keys($scheme->groups), $scheme->groups),
                'batches' => Batch::query()->with('subject')->where('academic_year_id', $enrollment->academic_year_id)->whereNull('archived_at')->get()
                    ->sortBy('name', SORT_NATURAL | SORT_FLAG_CASE)->values()
                    ->map(fn (Batch $b) => ['id' => $b->ulid, 'name' => $b->name, 'kind' => $b->kind->value, 'subject' => $b->isForSubject() ? $b->subject?->name : null])->all(),
                'sections' => Section::query()->active()->with(['schoolClass', 'stream'])
                    ->where('academic_year_id', $enrollment->academic_year_id)->where('school_class_id', $enrollment->school_class_id)
                    ->whereKeyNot($enrollment->section_id)->get()->sortBy(fn (Section $s) => $s->label(), SORT_NATURAL | SORT_FLAG_CASE)->values()
                    ->map(fn (Section $s) => ['id' => $s->ulid, 'label' => $s->label()])->all(),
            ],
        ];
    }
}
