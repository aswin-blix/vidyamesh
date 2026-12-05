<?php

namespace App\Platform\Identity\Models;

use App\Platform\Identity\Enums\ImpersonationEnd;
use App\Platform\Tenancy\Concerns\BelongsToSchool;
use App\Platform\Tenancy\Contracts\TenantOwnedModel;
use App\Support\Concerns\HasPublicId;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Vidyamesh support signed in as a school user, with a reason and a time limit (decision 76).
 * The school reads its own sessions; only App\Platform\Identity\Store\Impersonations writes them.
 *
 * @property int $id
 * @property string $ulid
 * @property int $organization_id
 * @property int $school_id
 * @property int $impersonator_id
 * @property int $user_id
 * @property int $membership_id
 * @property string $reason
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable $expires_at
 * @property ?CarbonImmutable $ended_at
 * @property ?ImpersonationEnd $end_reason
 * @property ?string $ip
 * @property ?int $user_device_id
 * @property-read User $impersonator
 * @property-read User $user
 */
class Impersonation extends Model implements TenantOwnedModel
{
    use BelongsToSchool;
    use HasPublicId;

    protected $guarded = ['id', 'ulid', 'organization_id', 'school_id'];

    protected function casts(): array
    {
        return [
            'started_at' => 'immutable_datetime',
            'expires_at' => 'immutable_datetime',
            'ended_at' => 'immutable_datetime',
            'end_reason' => ImpersonationEnd::class,
        ];
    }

    /** Running: not ended, and its time is not up. */
    public function isRunning(): bool
    {
        return $this->ended_at === null && $this->expires_at->isFuture();
    }

    /** @return BelongsTo<User, $this> */
    public function impersonator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'impersonator_id');
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
