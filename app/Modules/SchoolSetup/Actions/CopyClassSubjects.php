<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Copies another year's subjects of each class into a year, with their groups, periods and
 * order (decision 85). A class (or stream) that already has subjects this year is left as it
 * is; a subject, class or stream archived since is left out.
 */
final class CopyClassSubjects
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $sections) {}

    /** @return array{added: int, skipped: int} */
    public function handle(AcademicYear $into, AcademicYear $from): array
    {
        $this->sections->assertOpen($into);
        if ($into->is($from)) {
            throw ValidationException::withMessages(['from' => __('school_setup.sections.copy_same_year')]);
        }

        $taken = ClassSubject::query()->active()->where('academic_year_id', $into->id)->get()
            ->map(fn (ClassSubject $r) => "{$r->school_class_id}-{$r->stream_id}")->unique()->all();
        $sources = ClassSubject::query()->active()->with(ClassSubject::WITH)->where('academic_year_id', $from->id)->get();
        $counts = ['added' => 0, 'skipped' => 0];

        DB::transaction(function () use ($sources, $taken, $into, &$counts) {
            foreach ($sources as $source) {
                if (in_array("{$source->school_class_id}-{$source->stream_id}", $taken, true)
                    || $source->schoolClass->isArchived() || $source->stream?->isArchived() || $source->subject->isArchived()) {
                    $counts['skipped']++;

                    continue;
                }
                $row = ClassSubject::query()->where(['academic_year_id' => $into->id, 'school_class_id' => $source->school_class_id, 'stream_id' => $source->stream_id, 'subject_id' => $source->subject_id])->first()
                    ?? new ClassSubject(['academic_year_id' => $into->id, 'school_class_id' => $source->school_class_id, 'stream_id' => $source->stream_id, 'subject_id' => $source->subject_id]);
                $row->forceFill(['elective_group' => $source->elective_group, 'periods_per_week' => $source->periods_per_week, 'sort_order' => $source->sort_order, 'archived_at' => null])->save();
                $counts['added']++;
            }
        });

        $this->audit->record('school.class_subjects_copied', $into, null, ['from' => $from->name, ...$counts], label: $into->name);

        return $counts;
    }
}
