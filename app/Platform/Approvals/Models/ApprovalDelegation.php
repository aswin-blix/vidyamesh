<?php

namespace App\Platform\Approvals\Models;

use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An approver's stand-in for a range of dates (IST, both days included).
 *
 * @property int $id
 * @property string $ulid
 * @property int $delegator_id
 * @property int $delegate_id
 * @property CarbonImmutable $starts_on
 * @property CarbonImmutable $ends_on
 * @property ?string $reason
 * @property-read ?User $delegator
 * @property-read ?User $delegate
 */
class ApprovalDelegation extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $fillable = ['delegator_id', 'delegate_id', 'starts_on', 'ends_on', 'reason'];

    protected function casts(): array
    {
        return ['starts_on' => 'immutable_date', 'ends_on' => 'immutable_date'];
    }

    /** @return BelongsTo<User, $this> */
    public function delegator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function delegate(): BelongsTo
    {
        return $this->belongsTo(User::class, 'delegate_id');
    }

    public function auditSubjectType(): string
    {
        return 'approval_delegation';
    }
}
