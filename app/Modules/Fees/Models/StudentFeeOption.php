<?php

namespace App\Modules\Fees\Models;

use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Audit\Concerns\Auditable;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An optional fee head a student takes in a year (decision 113), from a day and until a day.
 * Never deleted; leaving it sets the last day.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_enrollment_id
 * @property int $fee_head_id
 * @property CarbonImmutable $starts_on
 * @property ?CarbonImmutable $ends_on
 * @property-read StudentEnrollment $enrollment
 * @property-read FeeHead $head
 */
class StudentFeeOption extends Model implements TenantOwnedModel
{
    use Auditable;
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function enrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'student_enrollment_id');
    }

    /** @return BelongsTo<FeeHead, $this> */
    public function head(): BelongsTo
    {
        return $this->belongsTo(FeeHead::class, 'fee_head_id');
    }

    /** Whether an installment that accrues on this day is charged. */
    public function covers(CarbonImmutable $day): bool
    {
        return $day->gte($this->starts_on) && ($this->ends_on === null || $day->lte($this->ends_on));
    }

    /** @return list<string> */
    protected function auditedFields(): array
    {
        return ['fee_head_id', 'starts_on', 'ends_on'];
    }

    public function auditLabel(): ?string
    {
        return $this->head->name;
    }
}
