<?php

namespace App\Modules\Students\Actions;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\Students\Enrollment\SubjectScheme;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Models\BatchStudent;
use App\Modules\Students\Models\EnrollmentEvent;
use App\Modules\Students\Models\EnrollmentSubject;
use App\Modules\Students\Models\PromotionBatch;
use App\Modules\Students\Models\PromotionDecision;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\TransferCertificate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Promotion into the next academic year, a section at a time (decision 108; document 09,
 * Section 4). Each student is promoted to the next class, kept back in the same class, or passed
 * out of the school's last class. Promotion never changes the year's enrollment: it is marked
 * promoted, detained or completed, keeps its class, section and roll number, and points to the
 * new enrollment made in the next year (roll number to be given; house and subject choices kept
 * where the new class offers them). A batch is taken back as a whole until the new enrollments
 * are used.
 */
final class PromoteStudents
{
    public function __construct(private readonly ChangeStudentStatus $status) {}

    /** The year after this one: the first to start after it ends. */
    public static function nextYear(AcademicYear $year): ?AcademicYear
    {
        return AcademicYear::query()->where('starts_on', '>', $year->ends_on->toDateString())->orderBy('starts_on')->first();
    }

    /** The class a promoted student goes to, if the class has one that is not archived. */
    public static function nextClass(SchoolClass $class): ?SchoolClass
    {
        $next = $class->next_class_id === null ? null : SchoolClass::query()->find($class->next_class_id);

        return $next !== null && $next->archived_at === null ? $next : null;
    }

    /**
     * The next year's sections of a class, by label.
     *
     * @return Collection<int, Section>
     */
    public static function sectionsOf(AcademicYear $year, int $classId): Collection
    {
        return Section::query()->with(Section::WITH)->where('academic_year_id', $year->id)->where('school_class_id', $classId)
            ->whereNull('archived_at')->get()->sortBy(fn (Section $s) => $s->label(), SORT_NATURAL | SORT_FLAG_CASE)->values();
    }

    /**
     * The section a student goes to unless someone chooses: the one of the same name (and stream), or the only one.
     *
     * @param  Collection<int, Section>  $candidates
     */
    public static function likelySection(Section $from, Collection $candidates): ?Section
    {
        $named = $candidates->filter(fn (Section $s) => mb_strtolower($s->name) === mb_strtolower($from->name));

        return $named->firstWhere('stream_id', $from->stream_id) ?? ($named->count() === 1 ? $named->first() : null)
            ?? ($candidates->count() === 1 ? $candidates->first() : null);
    }

    /**
     * Decides for some of the section's students. Those left out stay as they are, to be decided later.
     *
     * @param  list<array{enrollment: string, decision: string, section?: ?string}>  $decisions
     */
    public function apply(Section $section, array $decisions, int $userId): PromotionBatch
    {
        $from = $section->academicYear;
        if ($from->isClosed()) {
            throw ValidationException::withMessages(['section' => __('students.year_closed', ['year' => $from->name])]);
        }
        $to = self::nextYear($from) ?? throw ValidationException::withMessages(['section' => __('students.promotion.no_next_year', ['year' => $from->name])]);
        if ($to->isClosed()) {
            throw ValidationException::withMessages(['section' => __('students.year_closed', ['year' => $to->name])]);
        }
        $class = $section->schoolClass;
        $next = self::nextClass($class);
        $enrollments = StudentEnrollment::query()->with(['student', 'choices'])->where('section_id', $section->id)
            ->whereIn('ulid', array_column($decisions, 'enrollment'))->get()->keyBy('ulid');
        $already = StudentEnrollment::query()->where('academic_year_id', $to->id)->whereIn('student_id', $enrollments->pluck('student_id'))->pluck('student_id')->all();
        $targets = Section::query()->with(Section::WITH)->where('academic_year_id', $to->id)->whereNull('archived_at')->get()->keyBy('ulid');

        /** @var list<array{0: StudentEnrollment, 1: string, 2: ?Section}> $plan */
        $plan = [];
        $errors = [];
        foreach ($decisions as $i => $d) {
            $enrollment = $enrollments->get($d['enrollment']);
            $key = "decisions.{$i}";
            if ($enrollment === null || $enrollment->status !== EnrollmentStatus::Enrolled) {
                $errors[$key] = __('students.promotion.not_waiting');

                continue;
            }
            $name = $enrollment->student->full_name;
            if (in_array($enrollment->student_id, $already, true)) {
                $errors[$key] = __('students.promotion.already_in_year', ['name' => $name, 'year' => $to->name]);

                continue;
            }
            if ($d['decision'] === 'complete') {
                if ($next !== null) {
                    $errors[$key] = __('students.promotion.not_last_class', ['name' => $name, 'class' => $class->name, 'next' => $next->name]);
                }
                $plan[] = [$enrollment, 'complete', null];

                continue;
            }
            $wanted = $d['decision'] === 'promote' ? $next : $class;
            if ($wanted === null) {
                $errors[$key] = __('students.promotion.no_next_class', ['name' => $name, 'class' => $class->name]);

                continue;
            }
            $target = $targets->get((string) ($d['section'] ?? ''));
            if ($target === null || $target->school_class_id !== $wanted->id) {
                $errors[$key] = __('students.promotion.choose_section', ['name' => $name, 'class' => $wanted->name, 'year' => $to->name]);

                continue;
            }
            $plan[] = [$enrollment, $d['decision'], $target];
        }
        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
        if ($plan === []) {
            throw ValidationException::withMessages(['decisions' => __('students.promotion.nothing_chosen')]);
        }

        return DB::transaction(function () use ($section, $from, $to, $plan, $userId) {
            $batch = PromotionBatch::query()->create(['section_id' => $section->id, 'from_year_id' => $from->id, 'to_year_id' => $to->id, 'done_by' => $userId]);
            $houses = House::query()->whereNull('archived_at')->pluck('id')->all();
            foreach ($plan as [$enrollment, $decision, $target]) {
                if ($decision === 'complete') {
                    $enrollment->forceFill(['status' => EnrollmentStatus::Completed, 'left_on' => $from->ends_on->toDateString()])->save();
                    $this->status->passOut($enrollment->student, $from->ends_on, __('students.promotion.passed_out_reason', ['class' => $section->schoolClass->name]), $userId);
                    PromotionDecision::query()->create(['promotion_batch_id' => $batch->id, 'from_enrollment_id' => $enrollment->id, 'decision' => 'complete']);

                    continue;
                }
                $target ?? throw new LogicException('A promotion or detention has a section.');
                $new = StudentEnrollment::query()->create([
                    'student_id' => $enrollment->student_id,
                    'academic_year_id' => $to->id,
                    'school_class_id' => $target->school_class_id,
                    'section_id' => $target->id,
                    'stream_id' => $target->stream_id,
                    'house_id' => in_array($enrollment->house_id, $houses, true) ? $enrollment->house_id : null,
                    'status' => EnrollmentStatus::Enrolled,
                    'joined_on' => $to->starts_on->toDateString(),
                ]);
                // A choice is kept where the new class offers the same subject in the same group.
                $scheme = SubjectScheme::forEnrollment($new);
                foreach ($enrollment->choices as $choice) {
                    if ($scheme->offers($choice->group_key, $choice->subject_id)) {
                        EnrollmentSubject::query()->create(['student_enrollment_id' => $new->id, 'group_key' => $choice->group_key, 'subject_id' => $choice->subject_id]);
                    }
                }
                $enrollment->forceFill([
                    'status' => $decision === 'promote' ? EnrollmentStatus::Promoted : EnrollmentStatus::Detained,
                    'promoted_to_enrollment_id' => $new->id,
                ])->save();
                PromotionDecision::query()->create(['promotion_batch_id' => $batch->id, 'from_enrollment_id' => $enrollment->id, 'decision' => $decision, 'to_enrollment_id' => $new->id]);
            }

            return $batch;
        });
    }

    /** Whether the batch can still be taken back: nothing has been done with what it made. */
    public function inUse(PromotionBatch $batch): bool
    {
        foreach ($batch->decisions()->with(['fromEnrollment.student', 'toEnrollment'])->get() as $decision) {
            $new = $decision->toEnrollment;
            if ($new !== null) {
                // Every change to an enrollment (roll, house, subjects, section, batches) leaves an event.
                if ($new->status !== EnrollmentStatus::Enrolled || $new->roll_no !== null
                    || EnrollmentEvent::query()->where('student_enrollment_id', $new->id)->exists()
                    || BatchStudent::query()->where('student_enrollment_id', $new->id)->exists()) {
                    return true;
                }
            } elseif ($decision->fromEnrollment->student->status !== StudentStatus::Alumni
                || TransferCertificate::query()->where('student_id', $decision->fromEnrollment->student_id)->where('created_at', '>', $batch->created_at)->exists()) {
                return true;
            }
        }

        return false;
    }

    /** Takes a batch back: the new enrollments are cancelled (kept), the year's enrollments studying again. */
    public function undo(PromotionBatch $batch, string $reason, int $userId): void
    {
        if ($batch->undone_at !== null) {
            throw ValidationException::withMessages(['batch' => __('students.promotion.already_undone')]);
        }
        if ($batch->fromYear->isClosed() || $batch->toYear->isClosed()) {
            throw ValidationException::withMessages(['batch' => __('students.year_closed', ['year' => $batch->fromYear->isClosed() ? $batch->fromYear->name : $batch->toYear->name])]);
        }
        if ($this->inUse($batch)) {
            throw ValidationException::withMessages(['batch' => __('students.promotion.in_use', ['year' => $batch->toYear->name])]);
        }

        DB::transaction(function () use ($batch, $reason, $userId) {
            $today = CarbonImmutable::parse(CarbonImmutable::now('Asia/Kolkata')->toDateString());
            foreach ($batch->decisions()->with(['fromEnrollment.student', 'toEnrollment'])->get() as $decision) {
                $old = $decision->fromEnrollment;
                if ($decision->toEnrollment !== null) {
                    $decision->toEnrollment->forceFill(['status' => EnrollmentStatus::Cancelled])->save();
                    $old->forceFill(['status' => EnrollmentStatus::Enrolled, 'promoted_to_enrollment_id' => null])->save();
                } else {
                    $old->forceFill(['status' => EnrollmentStatus::Enrolled, 'left_on' => null])->save();
                    $this->status->backFromPassingOut($old->student, $today, __('students.promotion.undone_reason', ['reason' => $reason]), $userId);
                }
            }
            $batch->forceFill(['undone_at' => now(), 'undone_by' => $userId, 'undo_reason' => $reason])->save();
        });
    }
}
