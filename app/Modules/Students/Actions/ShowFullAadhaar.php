<?php

namespace App\Modules\Students\Actions;

use App\Modules\Students\Models\Student;
use App\Modules\Students\Support\AadhaarNumber;
use App\Platform\Audit\AuditLogger;

/** A student's full Aadhaar number (decision 96): shown on request, each showing logged. */
final class ShowFullAadhaar
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** As printed on the card, logging that this person saw it. Null if the school has only the last four digits. */
    public function show(Student $student): ?string
    {
        if ($student->aadhaar_no === null) {
            return null;
        }
        $this->audit->record('student.aadhaar_viewed', $student, label: $student->auditLabel());

        return AadhaarNumber::format($student->aadhaar_no);
    }
}
