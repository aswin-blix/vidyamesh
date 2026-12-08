<?php

namespace App\Modules\Fees\Models;

use App\Modules\Students\Models\StudentEnrollment;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * What a student owed when the school moved to Vidyamesh (decision 119), imported from its old
 * registers and raised as a due of their current year. Never changed or deleted; taking the
 * import back cancels the due.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $student_enrollment_id
 * @property int $fee_head_id
 * @property string $label
 * @property string $amount
 * @property CarbonImmutable $due_on
 * @property ?int $created_by
 * @property CarbonImmutable $created_at
 * @property-read StudentEnrollment $enrollment
 * @property-read FeeHead $head
 * @property-read ?FeeDemand $demand
 */
class FeeOpeningBalance extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'due_on' => 'immutable_date', 'created_at' => 'immutable_datetime'];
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

    /**
     * The due it was raised as.
     *
     * @return HasOne<FeeDemand, $this>
     */
    public function demand(): HasOne
    {
        return $this->hasOne(FeeDemand::class, 'source_id')->where('source_type', $this->getMorphClass())->latestOfMany('id');
    }
}
