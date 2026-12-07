<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\StudentStatusChange;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A student leaving and coming back (decision 106). Withdrawn or struck off: the enrollment of
 * the year they are in closes on the date, and the student is no longer studying. Re-admitted:
 * an enrollment opens again in a section of a year not closed: the year's own enrollment if they
 * had one, a new one otherwise. Each step is kept in the student's status history; the student's
 * own audit records the change. The admission number stays theirs.
 */
final class ChangeStudentStatus
{
    /** Withdrawn by the parents, struck off the rolls (for long absence, say), or transferred with a TC (decision 107). */
    public function leave(Student $student, StudentStatus $to, string $on, string $reason, int $userId, ?int $approvalId = null): StudentEnrollment
    {
        if (! in_array($to, [StudentStatus::Withdrawn, StudentStatus::StruckOff, StudentStatus::Transferred], true)) {
            throw ValidationException::withMessages(['status' => __('students.leaving.status_unknown')]);
        }
        if ($student->status !== StudentStatus::Active) {
            throw ValidationException::withMessages(['status' => __('students.leaving.not_studying', ['name' => $student->full_name])]);
        }
        $enrollment = self::current($student) ?? throw ValidationException::withMessages(['status' => __('students.leaving.not_enrolled', ['name' => $student->full_name])]);
        $date = CarbonImmutable::parse($on);
        $year = $enrollment->academicYear;
        if ($date->lessThan($enrollment->joined_on) || $date->greaterThan($year->ends_on) || $date->greaterThan(CarbonImmutable::now('Asia/Kolkata')->endOfDay())) {
            throw ValidationException::withMessages(['effective_on' => __('students.leaving.date_outside', ['from' => $enrollment->joined_on->format('d/m/Y'), 'to' => min($year->ends_on, CarbonImmutable::now('Asia/Kolkata'))->format('d/m/Y')])]);
        }

        return DB::transaction(function () use ($student, $to, $date, $reason, $userId, $approvalId, $enrollment) {
            $enrollment->forceFill([
                'status' => $to === StudentStatus::Transferred ? EnrollmentStatus::TransferredOut : EnrollmentStatus::Withdrawn,
                'left_on' => $date->toDateString(),
            ])->save();
            $this->record($student, $to, $date, $reason, $userId, $approvalId);

            return $enrollment;
        });
    }

    /**
     * A TC issued to a student who has already left (withdrawn, struck off, or transferred with a
     * TC since cancelled, decision 107): the enrollment they left keeps its last day and is marked
     * transferred out; the student becomes transferred from the day the TC is issued.
     */
    public function transferAfterLeaving(Student $student, StudentEnrollment $left, CarbonImmutable $on, string $reason, int $userId, int $approvalId): void
    {
        if (! in_array($student->status, [StudentStatus::Withdrawn, StudentStatus::StruckOff, StudentStatus::Transferred], true) || $left->left_on === null) {
            throw ValidationException::withMessages(['status' => __('students.leaving.not_left', ['name' => $student->full_name])]);
        }
        DB::transaction(function () use ($student, $left, $on, $reason, $userId, $approvalId) {
            $left->forceFill(['status' => EnrollmentStatus::TransferredOut])->save();
            if ($student->status !== StudentStatus::Transferred) {
                $this->record($student, StudentStatus::Transferred, $on, $reason, $userId, $approvalId);
            }
        });
    }

    /**
     * Passed out of the school's last class at the end of the year (decision 108): the student
     * becomes an alumnus. The enrollment is closed by the promotion that decides it.
     */
    public function passOut(Student $student, CarbonImmutable $on, string $reason, int $userId): void
    {
        if ($student->status !== StudentStatus::Active) {
            throw ValidationException::withMessages(['status' => __('students.leaving.not_studying', ['name' => $student->full_name])]);
        }
        $this->record($student, StudentStatus::Alumni, $on, $reason, $userId, null);
    }

    /** A promotion that passed a student out is taken back: studying again, and the history says why. */
    public function backFromPassingOut(Student $student, CarbonImmutable $on, string $reason, int $userId): void
    {
        if ($student->status !== StudentStatus::Alumni) {
            throw ValidationException::withMessages(['status' => __('students.leaving.not_left', ['name' => $student->full_name])]);
        }
        $this->record($student, StudentStatus::Active, $on, $reason, $userId, null);
    }

    /** Back into a section of a year not closed, from the date. */
    public function readmit(Student $student, string $sectionId, string $on, string $reason, int $userId): StudentEnrollment
    {
        if (! in_array($student->status, [StudentStatus::Withdrawn, StudentStatus::StruckOff, StudentStatus::Transferred], true)) {
            throw ValidationException::withMessages(['status' => __('students.leaving.not_left', ['name' => $student->full_name])]);
        }
        $section = Section::query()->with(Section::WITH)->where('ulid', $sectionId)->first()
            ?? throw ValidationException::withMessages(['section' => __('students.section_unknown')]);
        $year = $section->academicYear;
        if ($year->isClosed()) {
            throw ValidationException::withMessages(['section' => __('students.year_closed', ['year' => $year->name])]);
        }
        if ($section->archived_at !== null) {
            throw ValidationException::withMessages(['section' => __('students.section_archived', ['section' => $section->label()])]);
        }
        $date = CarbonImmutable::parse($on);
        if ($date->lessThan($year->starts_on) || $date->greaterThan($year->ends_on)) {
            throw ValidationException::withMessages(['effective_on' => __('students.leaving.date_in_year', ['year' => $year->name])]);
        }
        $existing = StudentEnrollment::query()->where('student_id', $student->id)->where('academic_year_id', $year->id)->first();
        if ($existing !== null && $existing->left_on !== null && $date->lessThan($existing->left_on)) {
            throw ValidationException::withMessages(['effective_on' => __('students.leaving.back_after_leaving', ['date' => $existing->left_on->format('d/m/Y')])]);
        }

        return DB::transaction(function () use ($student, $section, $year, $date, $reason, $userId, $existing) {
            $fields = ['school_class_id' => $section->school_class_id, 'section_id' => $section->id, 'stream_id' => $section->stream_id, 'status' => EnrollmentStatus::Enrolled];
            if ($existing !== null) {
                // The same year: their enrollment opens again; the roll number is given anew.
                $existing->forceFill([...$fields, 'left_on' => null, 'roll_no' => null])->save();
                $enrollment = $existing;
            } else {
                $enrollment = StudentEnrollment::query()->create(['student_id' => $student->id, 'academic_year_id' => $year->id, ...$fields, 'joined_on' => $date->toDateString()]);
            }
            $this->record($student, StudentStatus::Active, $date, $reason, $userId, null);

            return $enrollment;
        });
    }

    /** The enrollment the student is studying in: enrolled, in a year not closed, the latest. */
    public static function current(Student $student): ?StudentEnrollment
    {
        return StudentEnrollment::query()->with('academicYear')->where('student_id', $student->id)->where('status', EnrollmentStatus::Enrolled->value)->get()
            ->reject(fn (StudentEnrollment $e) => $e->academicYear->isClosed())
            ->sortByDesc(fn (StudentEnrollment $e) => $e->academicYear->starts_on->toDateString())->first();
    }

    private function record(Student $student, StudentStatus $to, CarbonImmutable $date, string $reason, int $userId, ?int $approvalId): void
    {
        $from = $student->status;
        $student->forceFill(['status' => $to])->save();
        StudentStatusChange::query()->create([
            'student_id' => $student->id, 'from_status' => $from, 'to_status' => $to, 'effective_on' => $date->toDateString(),
            'reason' => $reason, 'changed_by' => $userId, 'approval_request_id' => $approvalId,
        ]);
    }
}
