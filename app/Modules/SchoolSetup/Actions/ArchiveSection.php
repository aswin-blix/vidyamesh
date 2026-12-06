<?php

namespace App\Modules\SchoolSetup\Actions;

use App\Modules\SchoolSetup\Models\Section;
use App\Platform\Audit\AuditLogger;

/**
 * Archives a section, or brings it back while its name and room are still free (decision 85).
 * Never in a closed year. Once students are enrolled (Phase 2 M2), a section with students is
 * not archived.
 */
final class ArchiveSection
{
    public function __construct(private readonly AuditLogger $audit, private readonly SaveSections $save) {}

    public function archive(Section $section): Section
    {
        $this->save->assertOpen($section->academicYear);
        if (! $section->isArchived()) {
            $section->forceFill(['archived_at' => now()])->save();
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
