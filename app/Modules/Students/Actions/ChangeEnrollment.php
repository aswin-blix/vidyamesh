<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\Batch;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Subject;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Enums\EnrollmentEventKind;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\EnrollmentEvent;
use App\Modules\Students\Models\EnrollmentSubject;
use App\Modules\Students\Models\StudentEnrollment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes a student's year (decision 92): roll number, house, subject choices and batches, and
 * moving to another section of the class. Every change is written to the enrollment's history as
 * it reads then; the audit log records the enrollment's own columns. Nothing in a closed year
 * changes. The other enrollment actions make their changes through this class.
 */
final class ChangeEnrollment
{
    /**
     * @param  array{roll_no?: ?int, house?: ?string, choices?: array<string, ?string>, batches?: list<string>}  $data
     *                                                                                                                  house, subjects and batches by public ID; choices by group key
     */
    public function update(StudentEnrollment $enrollment, array $data, int $userId): StudentEnrollment
    {
        $this->assertChangeable($enrollment);

        return DB::transaction(function () use ($enrollment, $data, $userId) {
            if (array_key_exists('roll_no', $data)) {
                $this->setRoll($enrollment, $data['roll_no'], $userId);
            }
            if (array_key_exists('house', $data)) {
                $house = $data['house'] === null ? null : (House::query()->whereNull('archived_at')->where('ulid', $data['house'])->first()
                    ?? throw ValidationException::withMessages(['house' => __('students.enrollment.house_unknown')]));
                $this->setHouse($enrollment, $house, $userId);
            }
            if (array_key_exists('choices', $data)) {
                $this->setChoices($enrollment, $data['choices'], $userId);
            }
            if (array_key_exists('batches', $data)) {
                $this->setBatches($enrollment, $data['batches'], $userId);
            }

            return $enrollment->refresh();
        });
    }

    /**
     * Moves the student to another section of the same class in the year. A section of another
     * stream changes the stream, and choices of groups the new stream does not offer are dropped.
     * The roll number is emptied: it was the old section's.
     */
    public function move(StudentEnrollment $enrollment, string $sectionId, string $effectiveOn, string $reason, int $userId): StudentEnrollment
    {
        $this->assertChangeable($enrollment);
        $enrollment->loadMissing(['academicYear', 'section.schoolClass', 'section.stream', 'stream']);
        $to = Section::query()->with(['schoolClass', 'stream'])->where('ulid', $sectionId)->first()
            ?? throw ValidationException::withMessages(['section' => __('students.enrollment.section_unknown')]);
        if ($to->id === $enrollment->section_id) {
            throw ValidationException::withMessages(['section' => __('students.enrollment.section_same')]);
        }
        if ($to->academic_year_id !== $enrollment->academic_year_id || $to->school_class_id !== $enrollment->school_class_id) {
            throw ValidationException::withMessages(['section' => __('students.enrollment.section_other_class', ['class' => $enrollment->section->schoolClass->name])]);
        }
        if ($to->archived_at !== null) {
            throw ValidationException::withMessages(['section' => __('students.section_archived', ['section' => $to->label()])]);
        }
        $on = CarbonImmutable::parse($effectiveOn);
        $year = $enrollment->academicYear;
        if ($on->lt($enrollment->joined_on) || $on->lt($year->starts_on) || $on->gt($year->ends_on)) {
            throw ValidationException::withMessages(['effective_on' => __('students.enrollment.moved_outside', [
                'from' => $enrollment->joined_on->max($year->starts_on)->format('d/m/Y'), 'to' => $year->ends_on->format('d/m/Y'),
            ])]);
        }

        return DB::transaction(function () use ($enrollment, $to, $on, $reason, $userId) {
            $from = $enrollment->section;
            $fromStream = $enrollment->stream;
            $this->setRoll($enrollment, null, $userId, $reason, $on);
            $enrollment->forceFill(['section_id' => $to->id, 'stream_id' => $to->stream_id])->save();
            $this->record($enrollment, EnrollmentEventKind::SectionChange, $from->label(), $to->label(), $userId, $reason, $on);
            if ($fromStream?->id !== $to->stream_id) {
                $this->record($enrollment, EnrollmentEventKind::StreamChange, $fromStream?->name, $to->stream?->name, $userId, $reason, $on);
                // Choices of groups the new stream does not offer, and the batches that went with them.
                $scheme = SubjectScheme::forEnrollment($enrollment);
                $stale = [];
                foreach ($this->choices($enrollment) as $key => $subjectId) {
                    if (! $scheme->offers($key, $subjectId)) {
                        $stale[$key] = null;
                    }
                }
                if ($stale !== []) {
                    $this->setChoices($enrollment, $stale, $userId, $reason, $on, checked: false);
                }
            }

            return $enrollment->refresh();
        });
    }

    public function setRoll(StudentEnrollment $enrollment, ?int $roll, int $userId, ?string $reason = null, ?CarbonImmutable $on = null): void
    {
        $old = $enrollment->roll_no;
        if ($old === $roll) {
            return;
        }
        if ($roll !== null) {
            $holder = StudentEnrollment::query()->with('student')->where('section_id', $enrollment->section_id)
                ->where('status', EnrollmentStatus::Enrolled->value)->where('roll_no', $roll)->whereKeyNot($enrollment->id)->first();
            if ($holder !== null) {
                throw ValidationException::withMessages(['roll_no' => __('students.enrollment.roll_taken', ['roll' => $roll, 'name' => $holder->student->full_name])]);
            }
        }
        $enrollment->forceFill(['roll_no' => $roll])->save();
        $this->record($enrollment, EnrollmentEventKind::RollChange, $old === null ? null : (string) $old, $roll === null ? null : (string) $roll, $userId, $reason, $on);
    }

    /**
     * Gives a number to a student whose section's numbers were emptied a moment before, logging
     * the change from what it was. Answers whether it changed.
     */
    public function renumber(StudentEnrollment $enrollment, ?int $was, int $roll, int $userId, string $reason): bool
    {
        if ($was === $roll) {
            $enrollment->forceFill(['roll_no' => $roll])->saveQuietly();

            return false;
        }
        // The audit log compares with what it was, not with the emptied number.
        $enrollment->forceFill(['roll_no' => $was])->syncOriginal();
        $enrollment->forceFill(['roll_no' => $roll])->save();
        $this->record($enrollment, EnrollmentEventKind::RollChange, $was === null ? null : (string) $was, (string) $roll, $userId, $reason);

        return true;
    }

    public function setHouse(StudentEnrollment $enrollment, ?House $house, int $userId, ?string $reason = null): void
    {
        if ($enrollment->house_id === $house?->id) {
            return;
        }
        $old = $enrollment->house;
        $enrollment->forceFill(['house_id' => $house?->id])->save();
        $enrollment->setRelation('house', $house);
        $this->record($enrollment, EnrollmentEventKind::HouseChange, $old?->name, $house?->name, $userId, $reason);
    }

    /**
     * Sets choices by group key: a subject's public ID, or null to clear it. Groups left out keep
     * their choice. A student no longer taking a subject leaves its language and elective batches.
     *
     * @param  array<string, ?string>  $choices
     */
    public function setChoices(StudentEnrollment $enrollment, array $choices, int $userId, ?string $reason = null, ?CarbonImmutable $on = null, bool $checked = true): void
    {
        $enrollment->loadMissing('schoolClass');
        $scheme = SubjectScheme::forEnrollment($enrollment);
        $rows = EnrollmentSubject::query()->with('subject')->where('student_enrollment_id', $enrollment->id)->get()->keyBy('group_key');
        $changed = false;
        foreach ($choices as $key => $subjectId) {
            $key = SubjectScheme::key((string) $key);
            $subject = null;
            if ($subjectId !== null) {
                $subject = Subject::query()->where('ulid', $subjectId)->first();
                if ($checked && ($subject === null || ! $scheme->offers($key, $subject->id))) {
                    throw ValidationException::withMessages(["choices.{$key}" => __('students.enrollment.choice_invalid', [
                        'group' => $scheme->groups[$key]['name'] ?? $key, 'class' => $enrollment->schoolClass->name,
                    ])]);
                }
            }
            $row = $rows->get($key);
            if ($row?->subject_id === $subject?->id) {
                continue;
            }
            $group = $scheme->groups[$key]['name'] ?? $key;
            if ($subject === null) {
                $row?->delete();
            } elseif ($row === null) {
                EnrollmentSubject::query()->create(['student_enrollment_id' => $enrollment->id, 'group_key' => $key, 'subject_id' => $subject->id]);
            } else {
                $row->forceFill(['subject_id' => $subject->id])->save();
            }
            $this->record($enrollment, EnrollmentEventKind::SubjectChange,
                $row === null ? null : "{$group}: {$row->subject->name}", $subject === null ? null : "{$group}: {$subject->name}", $userId, $reason, $on);
            $changed = true;
        }
        if ($changed) {
            $this->leaveBatchesNotTaken($enrollment, $userId, $reason, $on);
        }
    }

    /**
     * Makes the student's batches exactly these, by public ID.
     *
     * @param  list<string>  $batchIds
     */
    public function setBatches(StudentEnrollment $enrollment, array $batchIds, int $userId): void
    {
        $wanted = Batch::query()->with('subject')->whereIn('ulid', array_values(array_unique($batchIds)))->get();
        if ($wanted->count() !== count(array_unique($batchIds))) {
            throw ValidationException::withMessages(['batches' => __('students.enrollment.batch_unknown')]);
        }
        $current = BatchStudent::query()->with('batch')->where('student_enrollment_id', $enrollment->id)->get();
        foreach ($current as $member) {
            if (! $wanted->contains('id', $member->batch_id)) {
                $this->leaveBatch($member, $userId);
            }
        }
        foreach ($wanted as $batch) {
            if (! $current->contains('batch_id', $batch->id)) {
                $this->joinBatch($enrollment, $batch, $userId);
            }
        }
    }

    /** Puts the student in the batch, if a batch of the year that takes them. Nothing if already in it. */
    public function joinBatch(StudentEnrollment $enrollment, Batch $batch, int $userId, ?string $reason = null): bool
    {
        $enrollment->loadMissing('student');
        if ($batch->academic_year_id !== $enrollment->academic_year_id || $batch->archived_at !== null) {
            throw ValidationException::withMessages(['batches' => __('students.enrollment.batch_other_year', ['batch' => $batch->name])]);
        }
        if ($batch->isForSubject() && ! $this->takes($enrollment, (int) $batch->subject_id)) {
            throw ValidationException::withMessages(['batches' => __('students.enrollment.batch_subject', [
                'name' => $enrollment->student->full_name, 'subject' => $batch->subject?->name, 'batch' => $batch->name,
            ])]);
        }
        if (BatchStudent::query()->where('batch_id', $batch->id)->where('student_enrollment_id', $enrollment->id)->exists()) {
            return false;
        }
        BatchStudent::query()->create(['batch_id' => $batch->id, 'student_enrollment_id' => $enrollment->id]);
        $this->record($enrollment, EnrollmentEventKind::BatchJoined, null, $batch->name, $userId, $reason);

        return true;
    }

    public function leaveBatch(BatchStudent $member, int $userId, ?string $reason = null, ?CarbonImmutable $on = null): void
    {
        $member->loadMissing(['batch', 'enrollment']);
        $member->delete();
        $this->record($member->enrollment, EnrollmentEventKind::BatchLeft, $member->batch->name, null, $userId, $reason, $on);
    }

    /** Whether the student takes the subject this year: on the class's list, or chosen. */
    public function takes(StudentEnrollment $enrollment, int $subjectId): bool
    {
        return in_array($subjectId, SubjectScheme::forEnrollment($enrollment)->takenWith($this->choices($enrollment)), true);
    }

    /** @return array<string, int> subject ID by group key */
    public function choices(StudentEnrollment $enrollment): array
    {
        return EnrollmentSubject::query()->where('student_enrollment_id', $enrollment->id)->pluck('subject_id', 'group_key')->map(fn ($id) => (int) $id)->all();
    }

    public function assertChangeable(StudentEnrollment $enrollment): void
    {
        $enrollment->loadMissing(['academicYear', 'student']);
        if ($enrollment->academicYear->isClosed()) {
            throw ValidationException::withMessages(['enrollment' => __('students.enrollment.year_closed', ['year' => $enrollment->academicYear->name])]);
        }
        if ($enrollment->status !== EnrollmentStatus::Enrolled) {
            throw ValidationException::withMessages(['enrollment' => __('students.enrollment.not_enrolled', ['name' => $enrollment->student->full_name])]);
        }
    }

    public function record(StudentEnrollment $enrollment, EnrollmentEventKind $kind, ?string $from, ?string $to, int $userId, ?string $reason = null, ?CarbonImmutable $on = null): void
    {
        EnrollmentEvent::query()->create([
            'student_enrollment_id' => $enrollment->id, 'kind' => $kind, 'from_value' => $from, 'to_value' => $to,
            'effective_on' => ($on ?? $this->today($enrollment))->toDateString(), 'reason' => $reason, 'changed_by' => $userId,
        ]);
    }

    /** Today in India, kept inside the enrollment's year. */
    private function today(StudentEnrollment $enrollment): CarbonImmutable
    {
        $year = $enrollment->academicYear;
        $today = CarbonImmutable::now('Asia/Kolkata')->startOfDay();
        $first = $enrollment->joined_on->max($year->starts_on);

        return $today->lt($first) ? $first : ($today->gt($year->ends_on) ? $year->ends_on : $today);
    }

    private function leaveBatchesNotTaken(StudentEnrollment $enrollment, int $userId, ?string $reason, ?CarbonImmutable $on): void
    {
        $taken = SubjectScheme::forEnrollment($enrollment)->takenWith($this->choices($enrollment));
        $members = BatchStudent::query()->with('batch')->where('student_enrollment_id', $enrollment->id)->get();
        foreach ($members as $member) {
            $batch = $member->batch;
            if ($batch->isForSubject() && ! in_array($batch->subject_id, $taken, true)) {
                $this->leaveBatch($member, $userId, $reason, $on);
            }
        }
    }
}
