<?php

namespace App\Modules\Staff\Support;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\Staff\Enums\AllocationKind;
use App\Modules\Staff\Enums\StaffType;
use App\Modules\Staff\Models\Staff;
use App\Modules\Staff\Models\TeachingAllocation;
use Illuminate\Database\Eloquent\Collection;

/**
 * Each working teacher's load in a year (decision 102): class teacher of, subjects by section
 * with periods a week where the class's list gives them, batches.
 */
final class Workload
{
    /** @return list<array<string, mixed>> one row per working teacher, or only `$only` */
    public static function rows(AcademicYear $year, ?Staff $only = null): array
    {
        $current = TeachingAllocation::query()->current()->where('academic_year_id', $year->id)
            ->with(['subject', 'batch', 'section.schoolClass', 'section.stream'])->get()->groupBy('staff_id');
        $periods = ClassSubject::query()->where('academic_year_id', $year->id)->whereNull('archived_at')->get()
            ->mapWithKeys(fn (ClassSubject $c) => ["{$c->school_class_id}|{$c->stream_id}|{$c->subject_id}" => $c->periods_per_week]);
        $teachers = $only !== null ? new Collection([$only->loadMissing('designation')])
            : Staff::query()->working()->where('staff_type', StaffType::Teaching->value)->with('designation')->orderBy('full_name')->get();

        return array_values($teachers->map(function (Staff $t) use ($current, $periods) {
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
        })->all());
    }
}
