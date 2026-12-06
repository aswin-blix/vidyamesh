<?php

namespace App\Modules\SchoolSetup\Structure;

use App\Modules\SchoolSetup\Enums\AcademicYearStatus;
use App\Modules\SchoolSetup\Models\Section;

/**
 * Whether a section of a year not yet closed uses a class, stream, shift or room (decision 85).
 * What a closed year used stays in its records, so it does not stop archiving.
 */
final class SectionUse
{
    /** @param  'school_class_id'|'stream_id'|'shift_id'|'room_id'  $column */
    public static function reason(string $column, int $id): ?string
    {
        $section = Section::query()->active()->with(Section::WITH)->where($column, $id)
            ->whereHas('academicYear', fn ($q) => $q->where('status', '!=', AcademicYearStatus::Closed->value))
            ->orderBy('id')->first();

        return $section === null ? null : (string) __('school_setup.sections.in_use', ['section' => $section->label(), 'year' => $section->academicYear->name]);
    }
}
