<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\PlanBasis;
use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * That an approved fee structure applies to a student's year, from a day and, once it no longer
 * does, until a day (decision 113). Written only by `FeePlans`; ended, never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_enrollment_id
 * @property int $fee_structure_id
 * @property PlanBasis $basis
 * @property CarbonImmutable $starts_on
 * @property ?CarbonImmutable $ends_on
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 * @property-read StudentEnrollment $enrollment
 * @property-read FeeStructure $structure
 */
class StudentFeePlan extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'basis' => PlanBasis::class, 'starts_on' => 'immutable_date', 'ends_on' => 'immutable_date',
            'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /** @return BelongsTo<FeeStructure, $this> */
    public function structure(): BelongsTo
    {
        return $this->belongsTo(FeeStructure::class, 'fee_structure_id');
    }

    /** Ended before it began: it charges nothing, as for an admission entered in the wrong class and corrected. */
    public function isVoid(): bool
    {
        return $this->ends_on !== null && $this->ends_on->lt($this->starts_on);
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['fee_structure_id', 'basis', 'starts_on', 'ends_on'];
    }

    public function auditLabel(): ?string
    {
        return $this->structure->name;
    }
}
