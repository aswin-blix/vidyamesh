<?php

namespace App\Modules\Staff\Actions;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Staff\Enums\AllocationKind;
use App\Modules\Staff\Enums\StaffType;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAllocation;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who teaches what in a year (decision 102): a section's class teacher and the teachers of its
 * subjects, a batch's teacher, a copy of another year's, and the end of a relieved teacher's.
 * A change ends the current row and starts another; only teaching staff who are working may be
 * given anything; nothing in a closed year changes. Each row is audited.
 */
final class SaveAllocations
{
    /**
     * @param  ?string  $classTeacher  a member of staff's public ID, or null for none
     * @param  array<string, ?string>  $subjects  subject public ID => member of staff's public ID or null; subjects left out keep theirs
     */
    public function section(Section $section, bool $setClassTeacher, ?string $classTeacher, array $subjects, int $userId): void
    {
        $section->loadMissing('academicYear');
        $this->assertOpen($section->academicYear);
        $offered = self::subjectsOf($section)->keyBy(fn (ClassSubject $c) => $c->subject->ulid);
        $wanted = [];
        foreach ($subjects as $subjectId => $staffId) {
            $row = $offered->get($subjectId) ?? throw ValidationException::withMessages(['subjects' => __('staff.allocation.subject_not_taught', ['section' => $section->label()])]);
            $wanted[$row->subject_id] = $staffId === null ? null : $this->teacher($staffId);
        }
        $classTeacherStaff = $setClassTeacher && $classTeacher !== null ? $this->teacher($classTeacher) : null;

        DB::transaction(function () use ($section, $setClassTeacher, $classTeacherStaff, $wanted, $userId) {
            if ($setClassTeacher) {
                $this->assign(AllocationKind::ClassTeacher, $section->academic_year_id, ['section_id' => $section->id], $classTeacherStaff, $userId);
            }
            foreach ($wanted as $subjectId => $staff) {
                $this->assign(AllocationKind::Subject, $section->academic_year_id, ['section_id' => $section->id, 'subject_id' => $subjectId], $staff, $userId);
            }
        });
    }

    public function batch(Batch $batch, ?string $staffId, int $userId): void
    {
        $batch->loadMissing('academicYear');
        $this->assertOpen($batch->academicYear);
        if ($batch->archived_at !== null) {
            throw ValidationException::withMessages(['batch' => __('staff.allocation.batch_archived', ['batch' => $batch->name])]);
        }
        $staff = $staffId === null ? null : $this->teacher($staffId);
        DB::transaction(fn () => $this->assign(AllocationKind::Batch, $batch->academic_year_id, ['batch_id' => $batch->id], $staff, $userId));
    }

    /**
     * Gives the sections and batches of `$to` that have nobody the teachers of the same section
     * (class, stream and name) or batch (name) in `$from`, where they still work here and the
     * subject is still on the class's list. Answers how many were given.
     */
    public function copy(AcademicYear $from, AcademicYear $to, int $userId): int
    {
        $this->assertOpen($to);
        if ($from->id === $to->id) {
            throw ValidationException::withMessages(['from' => __('staff.allocation.copy_same')]);
        }
        $current = TeachingAllocation::query()->current()->where('academic_year_id', $to->id)->get();
        $taken = fn (AllocationKind $kind, array $where) => $current->contains(fn (TeachingAllocation $a) => $a->kind === $kind
            && array_intersect_assoc(array_map('strval', $a->only(array_keys($where))), array_map('strval', $where)) === array_map('strval', $where));
        $key = fn (Section $s) => "{$s->school_class_id}|{$s->stream_id}|".mb_strtolower($s->name);
        $sections = Section::query()->where('academic_year_id', $to->id)->whereNull('archived_at')->get()->keyBy($key);
        $sourceSections = Section::query()->where('academic_year_id', $from->id)->get()->keyBy('id');
        $batches = Batch::query()->where('academic_year_id', $to->id)->whereNull('archived_at')->get()->keyBy(fn (Batch $b) => mb_strtolower($b->name));
        $sourceBatches = Batch::query()->where('academic_year_id', $from->id)->get()->keyBy('id');
        $source = TeachingAllocation::query()->current()->where('academic_year_id', $from->id)
            ->whereIn('staff_id', Staff::query()->working()->where('staff_type', StaffType::Teaching->value)->select('id'))->get();

        return DB::transaction(function () use ($source, $sections, $sourceSections, $batches, $sourceBatches, $key, $taken, $to, $userId) {
            $given = 0;
            $offered = [];
            foreach ($source as $a) {
                $staff = Staff::query()->find($a->staff_id);
                if ($a->kind === AllocationKind::Batch) {
                    $batch = $batches->get(mb_strtolower((string) $sourceBatches->get($a->batch_id)?->name));
                    if ($batch !== null && ! $taken(AllocationKind::Batch, ['batch_id' => $batch->id])) {
                        $this->assign(AllocationKind::Batch, $to->id, ['batch_id' => $batch->id], $staff, $userId);
                        $given++;
                    }

                    continue;
                }
                $old = $sourceSections->get($a->section_id);
                $section = $old === null ? null : $sections->get($key($old));
                if ($section === null) {
                    continue;
                }
                if ($a->kind === AllocationKind::ClassTeacher) {
                    if (! $taken(AllocationKind::ClassTeacher, ['section_id' => $section->id])) {
                        $this->assign(AllocationKind::ClassTeacher, $to->id, ['section_id' => $section->id], $staff, $userId);
                        $given++;
                    }

                    continue;
                }
                $subjectId = (int) $a->subject_id;
                $offered[$section->id] ??= self::subjectsOf($section)->pluck('subject_id')->all();
                if (in_array($subjectId, $offered[$section->id], true) && ! $taken(AllocationKind::Subject, ['section_id' => $section->id, 'subject_id' => $subjectId])) {
                    $this->assign(AllocationKind::Subject, $to->id, ['section_id' => $section->id, 'subject_id' => $subjectId], $staff, $userId);
                    $given++;
                }
            }

            return $given;
        });
    }

    /**
     * Ends everything a relieved member of staff was given in years not closed.
     *
     * @return int how many were ended
     */
    public function endFor(Staff $staff, int $userId): int
    {
        $open = AcademicYear::query()->get()->reject(fn (AcademicYear $y) => $y->isClosed())->pluck('id');
        $rows = TeachingAllocation::query()->current()->where('staff_id', $staff->id)->whereIn('academic_year_id', $open)->get();
        foreach ($rows as $row) {
            $row->forceFill(['ended_at' => now(), 'ended_by' => $userId])->save();
        }

        return $rows->count();
    }

    /**
     * The subjects on a section's class list this year (and its stream's), not archived.
     *
     * @return Collection<int, ClassSubject>
     */
    public static function subjectsOf(Section $section): Collection
    {
        return ClassSubject::query()->with('subject')
            ->where('academic_year_id', $section->academic_year_id)->where('school_class_id', $section->school_class_id)->whereNull('archived_at')
            ->where(fn ($q) => $q->whereNull('stream_id')->when($section->stream_id !== null, fn ($q) => $q->orWhere('stream_id', $section->stream_id)))
            ->get()
            ->sortBy([fn (ClassSubject $a, ClassSubject $b) => [$a->stream_id !== null, $a->sort_order] <=> [$b->stream_id !== null, $b->sort_order]])
            ->values();
    }

    /**
     * Ends the current row for this place if it is someone else's, and starts one for `$staff`.
     *
     * @param  array<string, int>  $place
     */
    private function assign(AllocationKind $kind, int $yearId, array $place, ?Staff $staff, int $userId): void
    {
        $current = TeachingAllocation::query()->current()->where('kind', $kind->value)->where($place)->first();
        if ($current?->staff_id === $staff?->id) {
            return;
        }
        $current?->forceFill(['ended_at' => now(), 'ended_by' => $userId])->save();
        if ($staff !== null) {
            TeachingAllocation::query()->create(['academic_year_id' => $yearId, 'kind' => $kind, ...$place, 'staff_id' => $staff->id]);
        }
    }

    /** A working teacher, by public ID. */
    private function teacher(string $ulid): Staff
    {
        $staff = Staff::query()->working()->where('ulid', $ulid)->first();
        if ($staff === null) {
            throw ValidationException::withMessages(['teacher' => __('staff.allocation.teacher_unknown')]);
        }
        if ($staff->staff_type !== StaffType::Teaching) {
            throw ValidationException::withMessages(['teacher' => __('staff.allocation.not_teaching', ['name' => $staff->full_name])]);
        }

        return $staff;
    }

    private function assertOpen(AcademicYear $year): void
    {
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['year' => __('staff.allocation.year_closed', ['year' => $year->name])]);
        }
    }
}
