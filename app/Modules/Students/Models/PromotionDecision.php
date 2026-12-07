<?php

namespace App\Modules\Students\Models;

use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a promotion decided for one student (decision 108): promote or detain (with the new
 * enrollment made) or complete (passed out). Only ever added to.
 *
 * @property int $id
 * @property string $ulid
 * @property int $promotion_batch_id
 * @property int $from_enrollment_id
 * @property string $decision promote, detain or complete
 * @property ?int $to_enrollment_id
 * @property CarbonImmutable $created_at
 * @property-read StudentEnrollment $fromEnrollment
 * @property-read ?StudentEnrollment $toEnrollment
 */
class PromotionDecision extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const DECISIONS = ['promote', 'detain', 'complete'];

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function fromEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'from_enrollment_id');
    }

    /** @return BelongsTo<StudentEnrollment, $this> */
    public function toEnrollment(): BelongsTo
    {
        return $this->belongsTo(StudentEnrollment::class, 'to_enrollment_id');
    }
}
