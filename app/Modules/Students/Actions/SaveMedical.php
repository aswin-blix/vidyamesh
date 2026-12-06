<?php

namespace App\Modules\Students\Actions;

use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentMedical;
use App\Platform\Audit\AuditLogger;

/** A student's medical details (decision 95): shown on request, each showing logged; saved with the values hidden in the log. */
final class SaveMedical
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** The details, logging that this person saw them. Null if the school has none. */
    public function show(Student $student): ?StudentMedical
    {
        $medical = StudentMedical::query()->where('student_id', $student->id)->first();
        $this->audit->record('student_medical.viewed', $medical ?? $student, label: "{$student->full_name} ({$student->admission_no})");

        return $medical;
    }

    /** @param  array<string, ?string>  $data */
    public function save(Student $student, array $data): StudentMedical
    {
        $medical = StudentMedical::query()->firstOrNew(['student_id' => $student->id]);
        $medical->fill(array_intersect_key($data, array_flip(StudentMedical::FIELDS)))->save();

        return $medical;
    }
}
