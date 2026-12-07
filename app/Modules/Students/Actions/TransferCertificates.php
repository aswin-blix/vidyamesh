<?php

namespace App\Modules\Students\Actions;

use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Enums\StudentStatus;
use App\Modules\Students\Enums\TcStatus;
use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentEnrollment;
use App\Modules\Students\Models\TransferCertificate;
use App\Modules\Students\StudentsServiceProvider;
use App\Modules\Students\Support\TransferCertificateData;
use App\Platform\Approvals\Approvals;
use App\Platform\Approvals\Models\ApprovalRequest;
use App\Platform\Documents\Documents;
use App\Platform\Documents\Models\GeneratedDocument;
use App\Platform\Sequences\Sequences;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * Transfer certificates (decision 107; document 09, Section 5). The office asks for one, filled
 * from the records; the Principal approves; only then is it numbered, printed and kept, and the
 * student marked transferred. A TC is never changed or deleted: a wrong one is cancelled, again
 * with the Principal's approval, and a corrected one issued with a new number.
 */
final class TransferCertificates
{
    public function __construct(
        private readonly Approvals $approvals,
        private readonly TransferCertificateData $data,
        private readonly ChangeStudentStatus $status,
        private readonly Documents $documents,
        private readonly Sequences $sequences,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * Asks for a TC. `last_attended_on` is typed for a student still studying; for one who has
     * left, it is the day they left.
     *
     * @param  array{language: string, last_attended_on?: ?string, applied_on: string, reason: string, going_to?: ?string, conduct: string, promotion: string, working_days?: ?int, days_present?: ?int, remarks?: ?string}  $input
     */
    public function prepare(Student $student, array $input, int $userId): TransferCertificate
    {
        $enrollment = $this->enrollmentFor($student);
        $today = self::today();
        if ($enrollment->left_on !== null) {
            $lastDay = $enrollment->left_on;
        } else {
            if (($input['last_attended_on'] ?? null) === null) {
                throw ValidationException::withMessages(['last_attended_on' => __('students.tc.last_day_needed')]);
            }
            $lastDay = CarbonImmutable::parse($input['last_attended_on']);
            $until = min($enrollment->academicYear->ends_on, $today);
            if ($lastDay->lessThan($enrollment->joined_on) || $lastDay->greaterThan($until)) {
                throw ValidationException::withMessages(['last_attended_on' => __('students.leaving.date_outside', ['from' => $enrollment->joined_on->format('d/m/Y'), 'to' => $until->format('d/m/Y')])]);
            }
        }
        $applied = CarbonImmutable::parse($input['applied_on']);
        if ($applied->lessThan($student->admission_date) || $applied->greaterThan($today)) {
            throw ValidationException::withMessages(['applied_on' => __('students.tc.applied_outside', ['from' => $student->admission_date->format('d/m/Y')])]);
        }

        return DB::transaction(function () use ($student, $enrollment, $input, $lastDay, $applied, $userId) {
            try {
                $tc = TransferCertificate::query()->create([
                    'student_id' => $student->id,
                    'student_enrollment_id' => $enrollment->id,
                    'language' => $input['language'],
                    'status' => TcStatus::Pending,
                    'last_attended_on' => $lastDay->toDateString(),
                    'applied_on' => $applied->toDateString(),
                    'reason' => $input['reason'],
                    'going_to' => $input['going_to'] ?? null,
                    'conduct' => $input['conduct'],
                    'promotion' => $input['promotion'],
                    'working_days' => $input['working_days'] ?? null,
                    'days_present' => $input['days_present'] ?? null,
                    'remarks' => $input['remarks'] ?? null,
                    'details' => $this->data->fromRecords($student, $enrollment, $input['language']),
                    'requested_by' => $userId,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['student' => __('students.tc.already_waiting', ['name' => $student->full_name])]);
            }
            $this->approvals->request(StudentsServiceProvider::TC_WORKFLOW, $tc, __('students.tc.request_title', ['name' => $student->full_name, 'number' => $student->admission_no]), [
                'student' => "{$student->full_name} ({$student->admission_no})",
                'tc_class' => $enrollment->placement(),
                'last_day' => $lastDay->format('d/m/Y'),
                'reason' => $input['reason'],
                'going_to' => $input['going_to'] ?? '—',
                'conduct' => $input['conduct'],
                'promotion' => __("students.tc.words.promotion.{$input['promotion']}"),
                'language' => __("students.tc.languages.{$input['language']}"),
            ]);

            return $tc->refresh();
        });
    }

    /**
     * Approved: the TC takes the next number, its PDF is drawn and kept, and the student leaves
     * (or, having left already, becomes transferred). Runs in the approval's transaction, so a
     * failure gives the number back.
     */
    public function issue(TransferCertificate $tc, ApprovalRequest $request): void
    {
        $userId = $this->tenancy->require()->userId ?? throw new LogicException('A TC is issued by someone.');
        $student = Student::query()->findOrFail($tc->student_id);
        $today = self::today();
        $number = $this->sequences->next(StudentsServiceProvider::TC_SERIES);

        // A student who passed out (decision 108) stays an alumnus: the TC only certifies it.
        if ($student->status === StudentStatus::Active) {
            $this->status->leave($student, StudentStatus::Transferred, $tc->last_attended_on->toDateString(), $tc->reason, $userId, $request->id);
        } elseif ($student->status !== StudentStatus::Alumni) {
            $this->status->transferAfterLeaving($student, StudentEnrollment::query()->findOrFail($tc->student_enrollment_id), $today, $tc->reason, $userId, $request->id);
        }

        $document = $this->documents->generate(StudentsServiceProvider::TC_DOCUMENT, $tc, $this->data->document($tc), $number, $student->full_name, $tc->language);
        $tc->forceFill([
            'status' => TcStatus::Issued,
            'tc_no' => $number,
            'issued_on' => $today->toDateString(),
            'generated_document_id' => $document->id,
            'decided_at' => now(),
        ])->save();
    }

    /** Rejected, withdrawn by who asked, or out of date: nothing was issued. */
    public function refuse(TransferCertificate $tc): void
    {
        $tc->forceFill(['status' => TcStatus::Refused, 'decided_at' => now()])->save();
    }

    /** Asks the Principal to cancel an issued TC, for a reason. */
    public function askToCancel(TransferCertificate $tc, string $reason, int $userId): TransferCertificate
    {
        if ($tc->status !== TcStatus::Issued) {
            throw ValidationException::withMessages(['reason' => __('students.tc.not_issued')]);
        }

        return DB::transaction(function () use ($tc, $reason, $userId) {
            $tc->forceFill(['status' => TcStatus::CancelPending, 'cancel_reason' => $reason, 'cancel_requested_by' => $userId])->save();
            $student = Student::query()->findOrFail($tc->student_id);
            $this->approvals->request(StudentsServiceProvider::TC_CANCEL_WORKFLOW, $tc, __('students.tc.cancel_title', ['number' => $tc->tc_no, 'name' => $student->full_name]), [
                'tc_no' => (string) $tc->tc_no,
                'student' => "{$student->full_name} ({$student->admission_no})",
                'reason' => $reason,
            ]);

            return $tc->refresh();
        });
    }

    /** Cancellation approved: the TC keeps its number, and checking its code says cancelled. */
    public function cancel(TransferCertificate $tc): void
    {
        $document = GeneratedDocument::query()->findOrFail($tc->generated_document_id);
        $this->documents->cancel($document, (string) $tc->cancel_reason);
        $tc->forceFill(['status' => TcStatus::Cancelled, 'cancelled_at' => now()])->save();
    }

    /** Cancellation rejected or withdrawn: the TC stands. */
    public function keepIssued(TransferCertificate $tc): void
    {
        $tc->forceFill(['status' => TcStatus::Issued, 'cancel_reason' => null, 'cancel_requested_by' => null])->save();
    }

    /** Today's date in India, as a date like the ones typed (decision 107: midnight IST is not a date). */
    private static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now('Asia/Kolkata')->toDateString());
    }

    /**
     * The enrollment a TC is for: the one the student studies in, or the one they left (for a
     * student withdrawn, struck off, or whose TC was cancelled).
     */
    private function enrollmentFor(Student $student): StudentEnrollment
    {
        $standing = TransferCertificate::query()->where('student_id', $student->id)->whereIn('status', [TcStatus::Issued->value, TcStatus::CancelPending->value])->value('tc_no');
        if ($standing !== null) {
            throw ValidationException::withMessages(['student' => __('students.tc.already_issued', ['name' => $student->full_name, 'number' => $standing])]);
        }

        $enrollment = match ($student->status) {
            StudentStatus::Active => ChangeStudentStatus::current($student),
            StudentStatus::Withdrawn, StudentStatus::StruckOff, StudentStatus::Transferred, StudentStatus::Alumni => StudentEnrollment::query()->with('academicYear')
                ->where('student_id', $student->id)->whereIn('status', [EnrollmentStatus::Withdrawn->value, EnrollmentStatus::TransferredOut->value, EnrollmentStatus::Completed->value])
                ->whereNotNull('left_on')->orderByDesc('left_on')->first(),
            default => null,
        };

        return $enrollment ?? throw ValidationException::withMessages(['student' => __('students.tc.not_possible', ['name' => $student->full_name])]);
    }
}
