<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Copies another year's sections into a year, with their stream, shift, medium, capacity and
 * room (decision 85). A section the year already has is left as it is; one whose class, stream
 * or shift has been archived is left out; a room already taken in the year is not copied.
 * The class teacher is not copied: teachers change from year to year.
 */
final class CopySections
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $save) {}

    /** @return array{added: int, skipped: int} */
    public function handle(AcademicYear $into, AcademicYear $from): array
    {
        $this->save->assertOpen($into);
        if ($into->is($from)) {
            throw ValidationException::withMessages(['from' => __('school_setup.sections.copy_same_year')]);
        }

        $sources = Section::query()->active()->with(Section::WITH)->where('academic_year_id', $from->id)->get();
        $counts = ['added' => 0, 'skipped' => 0];

        DB::transaction(function () use ($sources, $into, &$counts) {
            foreach ($sources as $source) {
                if ($source->schoolClass->isArchived() || $source->stream?->isArchived() || $source->shift?->isArchived()) {
                    $counts['skipped']++;

                    continue;
                }
                $copy = new Section([
                    'academic_year_id' => $into->id, 'school_class_id' => $source->school_class_id, 'stream_id' => $source->stream_id,
                    'name' => $source->name, 'shift_id' => $source->shift_id, 'medium' => $source->medium, 'capacity' => $source->capacity,
                    'room_id' => $source->room?->isArchived() ? null : $source->room_id,
                ]);
                try {
                    $this->save->assertFree($copy);
                } catch (ValidationException $e) {
                    if (! array_key_exists('room_id', $e->errors())) {
                        $counts['skipped']++;

                        continue;
                    }
                    $copy->room_id = null;
                }
                $copy->save();
                $counts['added']++;
            }
        });

        $this->audit->record('school.sections_copied', $into, null, ['from' => $from->name, ...$counts], label: $into->name);

        return $counts;
    }
}
