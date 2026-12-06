<?php

namespace App\Modules\SchoolSetup\Models;

use App\Modules\SchoolSetup\Enums\BatchKind;
use App\Modules\SchoolSetup\Models\Concerns\Archivable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A group of one academic year that cuts across sections, such as the Hindi group of Class 6 or
 * a NEET foundation batch (decision 85). Attendance, timetable, homework and fees will be able
 * to target it. It keeps its year; archived, never deleted; nothing in a closed year changes.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $academic_year_id
 * @property string $name
 * @property BatchKind $kind
 * @property ?int $subject_id
 * @property ?CarbonImmutable $archived_at
 * @property-read AcademicYear $academicYear
 * @property-read ?Subject $subject
 */
class Batch extends Model implements TenantOwnedModel
{
    use Archivable;
    use BelongsToSchool;
    use HasPublicId;

    public const WITH = ['academicYear', 'subject'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'archived_at'];

    protected function casts(): array
    {
        return ['kind' => BatchKind::class, 'archived_at' => 'immutable_datetime'];
    }

    /**
     * A language or elective batch is the class taught apart for one subject, so it takes only
     * students who take that subject (decisions 88, 92).
     */
    public function isForSubject(): bool
    {
        return in_array($this->kind, [BatchKind::Language, BatchKind::Elective], true) && $this->subject_id !== null;
    }

    /** @return BelongsTo<AcademicYear, $this> */
    public function academicYear(): BelongsTo
    {
        return $this->belongsTo(AcademicYear::class);
    }

    /** @return BelongsTo<Subject, $this> */
    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }
}
