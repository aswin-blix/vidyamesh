<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Models\Concerns\Archivable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A subject a class takes in one academic year (decision 85). Without a stream the whole
 * class takes it; with one, that stream's sections take it as well. Subjects sharing an
 * elective group are a choice: each student takes one (chosen per student in Phase 2 M2).
 * Taken off a class, the row is archived; added again, it comes back.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $academic_year_id
 * @property int $school_class_id
 * @property ?int $stream_id
 * @property int $subject_id
 * @property ?string $elective_group
 * @property ?int $periods_per_week
 * @property int $sort_order
 * @property ?CarbonImmutable $archived_at
 * @property-read AcademicYear $academicYear
 * @property-read SchoolClass $schoolClass
 * @property-read ?Stream $stream
 * @property-read Subject $subject
 */
class ClassSubject extends Model implements TenantOwnedModel
{
    use Archivable;
    use BelongsToSchool;
    use HasPublicId;

    public const WITH = ['academicYear', 'schoolClass', 'stream', 'subject'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['periods_per_week' => 'integer', 'sort_order' => 'integer', 'archived_at' => 'immutable_datetime'];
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

    /** @return BelongsTo<Stream, $this> */
    public function stream(): BelongsTo
    {
        return $this->belongsTo(Stream::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function isElective(): bool
    {
        return $this->elective_group !== null;
    }
}
