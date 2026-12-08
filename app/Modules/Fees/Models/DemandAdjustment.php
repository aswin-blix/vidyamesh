<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\AdjustmentKind;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An amount taken off a demand (decision 116): a concession now, a waiver or write-off later, or
 * the reversal of one that no longer applies. Never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $fee_demand_id
 * @property AdjustmentKind $kind
 * @property string $amount
 * @property ?int $student_concession_id
 * @property ?int $reverses_id
 * @property string $reason
 * @property ?int $approval_request_id
 * @property ?int $created_by
 * @property CarbonImmutable $created_at
 * @property-read FeeDemand $demand
 * @property-read ?StudentConcession $concession
 */
class DemandAdjustment extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const UPDATED_AT = null;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return ['kind' => AdjustmentKind::class, 'amount' => 'decimal:2', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<FeeDemand, $this> */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(FeeDemand::class, 'fee_demand_id');
    }

    /** @return BelongsTo<StudentConcession, $this> */
    public function concession(): BelongsTo
    {
        return $this->belongsTo(StudentConcession::class, 'student_concession_id');
    }
}
