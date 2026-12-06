<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\ClassSubject;
use App\Modules\SchoolSetup\Models\Section;

/**
 * Whether a year not yet closed uses a class, stream, shift, room or subject, in a section,
 * among a class's subjects or in a batch (decision 85). What a closed year used stays in its records, so it
 * does not stop archiving.
 */
final class StructureUse
{
    /** @param  'school_class_id'|'stream_id'|'shift_id'|'room_id'|'subject_id'  $column */
    public static function reason(string $column, int $id): ?string
    {
        $open = fn ($q) => $q->where('status', '!=', AcademicYearStatus::Closed->value);

        if ($column !== 'subject_id') {
            $section = Section::query()->active()->with(Section::WITH)->where($column, $id)->whereHas('academicYear', $open)->orderBy('id')->first();
            if ($section !== null) {
                return (string) __('school_setup.sections.in_use', ['section' => $section->label(), 'year' => $section->academicYear->name]);
            }
        }

        if (in_array($column, ['school_class_id', 'stream_id', 'subject_id'], true)) {
            $taken = ClassSubject::query()->active()->with(ClassSubject::WITH)->where($column, $id)->whereHas('academicYear', $open)->orderBy('id')->first();
            if ($taken !== null) {
                $class = trim("{$taken->schoolClass->name} {$taken->stream?->name}");

                return (string) __('school_setup.subjects.in_use', ['class' => $class, 'subject' => $taken->subject->name, 'year' => $taken->academicYear->name]);
            }
        }

        if ($column === 'subject_id') {
            $batch = Batch::query()->active()->with(Batch::WITH)->where('subject_id', $id)->whereHas('academicYear', $open)->orderBy('id')->first();
            if ($batch !== null) {
                return (string) __('school_setup.batches.in_use', ['batch' => $batch->name, 'year' => $batch->academicYear->name]);
            }
        }

        return null;
    }
}
