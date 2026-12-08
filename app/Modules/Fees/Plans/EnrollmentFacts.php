<?php

namespace App\Modules\Fees\Plans;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\StudentEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What decides a student's fees in a year (decision 113): class, stream, the section's medium,
 * whether they are new to the school, their RTE admission, the day they joined and whether they
 * left. Read from Students' models, as a core module's models may be.
 */
final class EnrollmentFacts
{
    /** Admissions for a year open about this many months before it starts. */
    public const ADMITTED_FOR_YEAR = 6;

    public function __construct(
        public readonly int $enrollmentId,
        public readonly int $studentId,
        public readonly int $classId,
        public readonly ?int $streamId,
        public readonly string $medium,
        public readonly bool $isNew,
        public readonly bool $isRte,
        /** The first day the student is in the class this year: the day they joined, or the year's first day. */
        public readonly CarbonImmutable $joinedOn,
        public readonly EnrollmentStatus $status,
        public readonly ?CarbonImmutable $leftOn,
    ) {}

    /** Left the school during the year: charged up to the day they left. */
    public function hasLeft(): bool
    {
        return in_array($this->status, [EnrollmentStatus::Withdrawn, EnrollmentStatus::TransferredOut], true) && $this->leftOn !== null;
    }

    /**
     * The year's enrollments, or some of them, keyed by enrollment ID. A cancelled admission (the
     * student's and the enrollment's) is not among them.
     *
     * @param  list<int>|null  $only
     * @return Collection<int, self>
     */
    public static function load(AcademicYear $year, ?array $only = null): Collection
    {
        $enrollments = StudentEnrollment::query()->with(['section', 'student'])->where('academic_year_id', $year->id)
            ->when($only !== null, fn ($q) => $q->whereIn('id', $only))->get();

        // New to the school: no enrollment in an earlier year, and admitted for this year. A school
        // that starts on Vidyamesh imports its students into one year only, so the admission date
        // tells those who were already there.
        $continuing = StudentEnrollment::query()->whereIn('student_id', $enrollments->pluck('student_id')->unique()->values())
            ->whereHas('academicYear', fn ($q) => $q->where('starts_on', '<', $year->starts_on->toDateString()))
            ->distinct()->pluck('student_id')->map(fn ($id) => (int) $id)->flip();

        return $enrollments->mapWithKeys(fn (StudentEnrollment $e) => [$e->id => new self(
            $e->id,
            $e->student_id,
            $e->school_class_id,
            $e->stream_id,
            (string) $e->section->medium,
            ! $continuing->has($e->student_id) && $e->student->admission_date->gte($year->starts_on->subMonths(self::ADMITTED_FOR_YEAR)),
            $e->student->is_rte,
            $e->joined_on->max($year->starts_on),
            $e->status,
            $e->left_on,
        )]);
    }
}
