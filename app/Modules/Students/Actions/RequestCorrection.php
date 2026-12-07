<?php

namespace App\Modules\Students\Actions;

use App\Modules\Students\Models\Student;
use App\Modules\Students\Models\StudentCorrection;
use App\Modules\Students\StudentsServiceProvider;
use App\Platform\Approvals\Approvals;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Asks the Principal to correct a student's name, date of birth or category (decision 98;
 * document 08, Section 4). Nothing changes until it is approved; CorrectionHandler applies it.
 */
final class RequestCorrection
{
    public function __construct(private readonly Approvals $approvals) {}

    /**
     * @param  array<string, ?string>  $wanted  field => the value asked for, for the fields that differ
     */
    public function handle(Student $student, array $wanted, ?string $reason, int $userId): StudentCorrection
    {
        $reason = trim((string) $reason);
        if ($reason === '' || mb_strlen($reason) > 300) {
            throw ValidationException::withMessages(['correction_reason' => __('students.correction.reason_needed')]);
        }
        if (self::waiting($student) !== null) {
            throw ValidationException::withMessages(['correction_reason' => __('students.correction.already_waiting')]);
        }

        $changes = [];
        foreach ($wanted as $field => $to) {
            $changes[$field] = ['from' => StudentCorrection::value($student, $field), 'to' => $to];
        }

        return DB::transaction(function () use ($student, $changes, $reason, $userId) {
            try {
                $correction = StudentCorrection::query()->create([
                    'student_id' => $student->id, 'changes' => $changes, 'reason' => $reason, 'status' => 'pending', 'requested_by' => $userId,
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['correction_reason' => __('students.correction.already_waiting')]);
            }
            $this->approvals->request(
                StudentsServiceProvider::CORRECTION_WORKFLOW,
                $correction,
                __('students.correction.title', ['name' => $student->full_name, 'number' => $student->admission_no]),
                $this->payload($student, $changes, $reason),
            );

            return $correction->refresh();
        });
    }

    /** The correction waiting for this student, if any. */
    public static function waiting(Student $student): ?StudentCorrection
    {
        return StudentCorrection::query()->where('student_id', $student->id)->where('status', 'pending')->first();
    }

    /**
     * What the Principal reads: each field as it is and as asked, in words.
     *
     * @param  array<string, array{from: ?string, to: ?string}>  $changes
     * @return array<string, string>
     */
    private function payload(Student $student, array $changes, string $reason): array
    {
        $shown = fn (string $field, ?string $value) => match (true) {
            $value === null => __('students.correction.none'),
            $field === 'date_of_birth' => CarbonImmutable::parse($value)->format('d/m/Y'),
            $field === 'category' => __("students.export.categories.{$value}"),
            default => $value,
        };
        $payload = ['student' => "{$student->full_name} ({$student->admission_no})"];
        foreach ($changes as $field => $change) {
            $payload[$field] = $shown($field, $change['from']).' → '.$shown($field, $change['to']);
        }

        return [...$payload, 'reason' => $reason];
    }
}
