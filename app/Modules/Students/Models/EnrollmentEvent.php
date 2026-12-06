<?php

namespace App\Modules\Students\Models;

use App\Modules\Students\Enums\EnrollmentEventKind;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One change in a student's year, as it read then (decision 92). Never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_enrollment_id
 * @property EnrollmentEventKind $kind
 * @property ?string $from_value
 * @property ?string $to_value
 * @property CarbonImmutable $effective_on
 * @property ?string $reason
 * @property ?int $changed_by
 * @property CarbonImmutable $created_at
 * @property-read StudentEnrollment $enrollment
 */
class EnrollmentEvent extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['kind' => EnrollmentEventKind::class, 'effective_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }
}
