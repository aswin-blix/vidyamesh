<?php

namespace App\Platform\Identity\Models;

use App\Platform\Access\Models\Role;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Support\Concerns\HasPublicId;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * Where a person may enter, and as what: staff at one school, guardian at
 * another, group admin of an organization, or platform staff.
 *
 * Row-level security shows a person their own memberships in every
 * organization, and shows a tenant only its own.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property ?int $organization_id
 * @property ?int $school_id
 * @property int $access_scope_id
 * @property MemberType $member_type
 * @property ?int $member_id
 * @property MembershipStatus $status
 * @property ?Carbon $last_used_at
 * @property-read ?School $school
 * @property-read ?Organization $organization
 * @property-read Collection<int, Role> $roles
 * @property-read ?User $user
 */
class Membership extends Model
{
    use HasPublicId;

    protected $guarded = ['id', 'ulid'];

    protected function casts(): array
    {
        return [
            'member_type' => MemberType::class,
            'status' => MembershipStatus::class,
            'last_used_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Role, $this> */
    public function roles(): BelongsToMany
    {
        return $this->belongsToMany(Role::class, 'role_assignments');
    }

    /** @return BelongsTo<School, $this> */
    public function school(): BelongsTo
    {
        return $this->belongsTo(School::class);
    }

    /** @return BelongsTo<Organization, $this> */
    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }
}
