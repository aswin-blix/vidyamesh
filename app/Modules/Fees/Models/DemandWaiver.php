<?php

namespace App\Modules\Fees\Models;

use App\Modules\Fees\Enums\AdjustmentKind;
use App\Modules\Fees\Enums\WaiverStatus;
use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A waiver or write-off asked for on a due (decision 117): approved through the approval engine,
 * then an adjustment of the due. Decided once; never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $fee_demand_id
 * @property AdjustmentKind $kind waiver or write_off
 * @property string $amount
 * @property string $reason
 * @property WaiverStatus $status
 * @property int $requested_by
 * @property ?CarbonImmutable $decided_at
 * @property CarbonImmutable $created_at
 * @property-read FeeDemand $demand
 */
class DemandWaiver extends Model implements ApprovalSubject, TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'status', 'decided_at'];

    protected function casts(): array
    {
        return [
            'kind' => AdjustmentKind::class, 'amount' => 'decimal:2', 'status' => WaiverStatus::class,
            'decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime',
        ];
    }

    /** @return BelongsTo<FeeDemand, $this> */
    public function demand(): BelongsTo
    {
        return $this->belongsTo(FeeDemand::class, 'fee_demand_id');
    }

    /** What is approved: it must not change while the request waits. */
    public function approvalFingerprint(): array
    {
        return ['demand' => $this->fee_demand_id, 'kind' => $this->kind->value, 'amount' => (string) $this->amount];
    }
}
