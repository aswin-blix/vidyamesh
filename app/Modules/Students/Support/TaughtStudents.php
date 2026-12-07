<?php

namespace App\Modules\Students\Support;

use App\Modules\Staff\Contracts\TeachingScope;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;

/**
 * The students a teacher with `students.own.view` sees (decision 103): those enrolled in the
 * sections they are class teacher of or teach a subject in, and the members of their batches.
 */
final readonly class TaughtStudents
{
    /**
     * @param  list<int>  $sections
     * @param  list<int>  $batches
     */
    public function __construct(public array $sections, public array $batches) {}

    public static function ofSignedIn(): self
    {
        $scope = app(TeachingScope::class);

        return new self($scope->sectionsTaught(), $scope->batchesTaught());
    }

    public function includes(Student $student): bool
    {
        return StudentEnrollment::query()->where('student_id', $student->id)->where('status', EnrollmentStatus::Enrolled->value)
            ->where(fn ($q) => $q->whereIn('section_id', $this->sections)
                ->orWhereIn('id', BatchStudent::query()->whereIn('batch_id', $this->batches)->select('student_enrollment_id')))
            ->exists();
    }
}
