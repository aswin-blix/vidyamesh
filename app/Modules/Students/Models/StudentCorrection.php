<?php

namespace App\Modules\Students\Models;

use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A correction to a student's name, date of birth or category, waiting for the Principal or
 * decided (decision 98). The student changes only when it is approved. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property array<string, array{from: ?string, to: ?string}> $changes
 * @property string $reason
 * @property string $status pending, approved, rejected, cancelled or expired
 * @property int $requested_by
 * @property ?CarbonImmutable $decided_at
 * @property CarbonImmutable $created_at
 * @property-read Student $student
 */
class StudentCorrection extends Model implements ApprovalSubject, TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    /** What only a correction changes, once a student is admitted. */
    public const FIELDS = ['full_name', 'date_of_birth', 'category'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['changes' => 'array', 'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * The student's values as they are now: if one changes while the correction waits, it is out
     * of date and is not applied.
     *
     * @return array<string, mixed>
     */
    public function approvalFingerprint(): array
    {
        $student = Student::query()->find($this->student_id);

        return ['status' => $this->status, ...array_map(fn (string $field) => $student === null ? null : self::value($student, $field), array_combine(self::FIELDS, self::FIELDS))];
    }

    /** A field as the correction records it: text, a date as YYYY-MM-DD, a category's value. */
    public static function value(Student $student, string $field): ?string
    {
        return match ($field) {
            'date_of_birth' => $student->date_of_birth->toDateString(),
            'category' => $student->category?->value,
            default => $student->full_name,
        };
    }
}
