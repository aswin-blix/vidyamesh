<?php

namespace App\Modules\Fees\Models;

use App\Platform\Approvals\Contracts\ApprovalSubject;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A request to cancel a receipt (decision 121): asked with a reason, approved through the
 * approval engine, and only then is its payment reversed. Decided once; never changed or deleted.
 *
 * @property int $id
 * @property string $ulid
 * @property int $school_id
 * @property int $receipt_id
 * @property string $reason
 * @property string $status waiting, approved, rejected or withdrawn
 * @property int $requested_by
 * @property ?CarbonImmutable $decided_at
 * @property CarbonImmutable $created_at
 * @property-read Receipt $receipt
 */
class ReceiptCancellation extends Model implements ApprovalSubject, TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public const WAITING = 'waiting';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const WITHDRAWN = 'withdrawn';

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id', 'status', 'decided_at'];

    protected function casts(): array
    {
        return ['decided_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    /** @return BelongsTo<Receipt, $this> */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }

    /** What is approved: it must not change while the request waits. */
    public function approvalFingerprint(): array
    {
        return ['receipt' => $this->receipt_id, 'reason' => $this->reason];
    }
}
