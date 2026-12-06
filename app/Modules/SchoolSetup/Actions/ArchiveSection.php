<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;
use PDOException;

/**
 * Archives a section, or brings it back while its name and room are still free (decision 85).
 * Never in a closed year. A section with students enrolled is not archived: the database refuses
 * it (decision 90), and the refusal is shown here.
 */
final class ArchiveSection
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $save) {}

    public function archive(Section $section): Section
    {
        $this->save->assertOpen($section->academicYear);
        if (! $section->isArchived()) {
            try {
                $section->forceFill(['archived_at' => now()])->save();
            } catch (PDOException $e) {
                throw str_contains($e->getMessage(), 'sections_have_students')
                    ? ValidationException::withMessages(['section' => __('school_setup.sections.has_students', ['section' => $this->save->label($section)])])
                    : $e;
            }
            $this->audit->record('school.section_archived', $section, label: $this->save->label($section));
        }

        return $section;
    }

    public function restore(Section $section): Section
    {
        $this->save->assertOpen($section->academicYear);
        if ($section->isArchived()) {
            $this->save->assertFree($section);
            $section->forceFill(['archived_at' => null])->save();
            $this->audit->record('school.section_restored', $section, label: $this->save->label($section));
        }

        return $section;
    }
}
