<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\StudentEnrollment;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Who is in a batch (decision 92): students added by name or all who take its subject, and
 * students taken out. Each goes through ChangeEnrollment, so the student's history shows it.
 */
final class ChangeBatchMembers
{
    public function __construct(private readonly ChangeEnrollment $change) {}

    /**
     * @param  list<string>  $enrollmentIds  public IDs
     * @return int how many were added (those already in it are skipped)
     */
    public function add(Batch $batch, array $enrollmentIds, int $userId): int
    {
        $this->assertOpen($batch);
        $enrollments = StudentEnrollment::query()->with(['student', 'academicYear'])->whereIn('ulid', array_values(array_unique($enrollmentIds)))->get();
        if ($enrollments->count() !== count(array_unique($enrollmentIds))) {
            throw ValidationException::withMessages(['students' => __('students.enrollment.student_unknown')]);
        }

        return DB::transaction(function () use ($batch, $enrollments, $userId) {
            $added = 0;
            foreach ($enrollments as $enrollment) {
                $this->change->assertChangeable($enrollment);
                $added += $this->change->joinBatch($enrollment, $batch, $userId) ? 1 : 0;
            }

            return $added;
        });
    }

    /** Adds every enrolled student of the year who takes the batch's subject. */
    public function addTakers(Batch $batch, int $userId): int
    {
        $this->assertOpen($batch);
        if (! $batch->isForSubject()) {
            throw ValidationException::withMessages(['batch' => __('students.batches.no_subject', ['batch' => $batch->name])]);
        }
        $subjectId = (int) $batch->subject_id;

        return DB::transaction(function () use ($batch, $subjectId, $userId) {
            $enrollments = StudentEnrollment::query()->with(['student', 'academicYear', 'choices'])
                ->where('academic_year_id', $batch->academic_year_id)->where('status', EnrollmentStatus::Enrolled->value)->get();
            $schemes = [];
            $added = 0;
            foreach ($enrollments as $enrollment) {
                $key = "{$enrollment->school_class_id}:{$enrollment->stream_id}";
                $scheme = $schemes[$key] ??= SubjectScheme::forEnrollment($enrollment);
                $choices = $enrollment->choices->pluck('subject_id', 'group_key')->map(fn ($id) => (int) $id)->all();
                if (in_array($subjectId, $scheme->takenWith($choices), true)) {
                    $added += $this->change->joinBatch($enrollment, $batch, $userId) ? 1 : 0;
                }
            }

            return $added;
        });
    }

    public function remove(Batch $batch, string $enrollmentId, int $userId): void
    {
        $this->assertOpen($batch);
        $member = BatchStudent::query()->with(['batch', 'enrollment.academicYear'])->where('batch_id', $batch->id)
            ->whereHas('enrollment', fn ($q) => $q->where('ulid', $enrollmentId))->first()
            ?? throw ValidationException::withMessages(['student' => __('students.batches.not_member')]);
        $this->change->leaveBatch($member, $userId);
    }

    private function assertOpen(Batch $batch): void
    {
        $batch->loadMissing('academicYear');
        if ($batch->academicYear->isClosed()) {
            throw ValidationException::withMessages(['batch' => __('students.enrollment.year_closed', ['year' => $batch->academicYear->name])]);
        }
        if ($batch->archived_at !== null) {
            throw ValidationException::withMessages(['batch' => __('students.batches.archived', ['batch' => $batch->name])]);
        }
    }
}
