<?php

namespace App\Modules\Students\Models;

use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\House;
use App\Modules\SchoolSetup\Models\SchoolClass;
use App\Modules\SchoolSetup\Models\Section;
use App\Modules\SchoolSetup\Models\Stream;
use App\Modules\Students\Enums\EnrollmentStatus;
use App\Modules\Students\Events\EnrollmentChanged;
use App\Modules\Students\Models\Scopes\NotCancelled;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A student's place in one academic year: class, section and stream (decision 90), roll number,
 * house, subject choices and batches (decision 92). One per student and year; it keeps both, and
 * nothing in a closed year changes. Never deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_id
 * @property int $academic_year_id
 * @property int $school_class_id
 * @property int $section_id
 * @property ?int $stream_id
 * @property ?int $roll_no
 * @property ?int $house_id
 * @property EnrollmentStatus $status
 * @property CarbonImmutable $joined_on
 * @property ?CarbonImmutable $left_on
 * @property ?int $promoted_to_enrollment_id the next year's enrollment, once promoted or kept back (decision 108)
 * @property-read Student $student
 * @property-read AcademicYear $academicYear
 * @property-read SchoolClass $schoolClass
 * @property-read Section $section
 * @property-read ?Stream $stream
 * @property-read ?House $house
 * @property-read Collection<int, EnrollmentSubject> $choices
 * @property-read Collection<int, BatchStudent> $batchMemberships
 * @property-read Collection<int, EnrollmentEvent> $events
 */
class StudentEnrollment extends Model implements TenantOwnedModel
{
    /** A cancelled admission (decision 104) is left out of everything. */
    protected static function booted(): void
    {
        static::addGlobalScope(new NotCancelled);

        // What other modules follow, such as each student's fees (decision 113).
        static::saved(function (StudentEnrollment $enrollment): void {
            if ($enrollment->wasRecentlyCreated || $enrollment->wasChanged(self::FOLLOWED)) {
                event(new EnrollmentChanged($enrollment->id));
            }
        });
    }

    /** The columns whose change other modules hear about through `EnrollmentChanged`. */
    public const FOLLOWED = ['school_class_id', 'section_id', 'stream_id', 'status', 'joined_on', 'left_on'];

    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    public const WITH = ['academicYear', 'schoolClass', 'section', 'stream'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['status' => EnrollmentStatus::class, 'joined_on' => 'immutable_date', 'left_on' => 'immutable_date', 'roll_no' => 'integer'];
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

    /** @return BelongsTo<House, $this> */
    public function house(): BelongsTo
    {
        return $this->belongsTo(House::class);
    }

    /** @return HasMany<EnrollmentSubject, $this> */
    public function choices(): HasMany
    {
        return $this->hasMany(EnrollmentSubject::class);
    }

    /** @return HasMany<BatchStudent, $this> */
    public function batchMemberships(): HasMany
    {
        return $this->hasMany(BatchStudent::class);
    }

    /** @return HasMany<EnrollmentEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(EnrollmentEvent::class);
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
        return ['academic_year_id', 'school_class_id', 'section_id', 'stream_id', 'roll_no', 'house_id', 'status', 'joined_on', 'left_on'];
    }
}
