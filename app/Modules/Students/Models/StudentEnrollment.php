<?php

namespace App\Modules\Students\Models;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A student's place in one academic year: class, section and stream (decision 90). One per
 * student and year; it keeps both, and nothing in a closed year changes. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $school_class_id
 * @property int $section_id
 * @property ?int $stream_id
 * @property EnrollmentStatus $status
 * @property CarbonImmutable $joined_on
 * @property ?CarbonImmutable $left_on
 * @property-read Student $student
 * @property-read AcademicYear $academicYear
 * @property-read SchoolClass $schoolClass
 * @property-read Section $section
 * @property-read ?Stream $stream
 */
class StudentEnrollment extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    public const WITH = ['academicYear', 'schoolClass', 'section', 'stream'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['status' => EnrollmentStatus::class, 'joined_on' => 'immutable_date', 'left_on' => 'immutable_date'];
    }

    /** @return BelongsTo<Student, $this> */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<SchoolClass, $this> */
    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class);
    }

    /** @return BelongsTo<Section, $this> */
    public function section(): BelongsTo
    {
        return $this->belongsTo(Section::class);
    }

    /** @return BelongsTo<Stream, $this> */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    /** "6 A" or "11 Science A": what lists and the log show. */
    public function placement(): string
    {
        $this->loadMissing(['section.schoolClass', 'section.stream']);

        return $this->section->label();
    }

    public function auditLabel(): string
    {
        $this->loadMissing(['student', 'academicYear']);

        return "{$this->student->full_name}, {$this->placement()} ({$this->academicYear->name})";
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['academic_year_id', 'school_class_id', 'section_id', 'stream_id', 'status', 'joined_on', 'left_on'];
    }
}
