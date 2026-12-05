<?php

namespace App\Platform\Approvals\Models;

use App\Platform\Approvals\Enums\Decision;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One decision on a request. Never changed or deleted.
 *
 * @property int $id
 * @property int $approval_request_id
 * @property ?int $step_no
 * @property ?int $actor_id
 * @property ?int $on_behalf_of
 * @property Decision $decision
 * @property ?string $comment
 * @property CarbonImmutable $acted_at
 * @property-read ?User $actor
 * @property-read ?User $onBehalfOf
 */
class ApprovalAction extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    public $timestamps = false;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['decision' => Decision::class, 'acted_at' => 'immutable_datetime', 'step_no' => 'integer'];
    }

    /** @return BelongsTo<User, $this> */
    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }

    /** @return BelongsTo<User, $this> */
    public function onBehalfOf(): BelongsTo
    {
        return $this->belongsTo(User::class, 'on_behalf_of');
    }
}
