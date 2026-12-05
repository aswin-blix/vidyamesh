<?php

namespace App\Platform\Access\Models;

use App\Platform\Identity\Models\Membership;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A membership holding a role. The database refuses a pair from two different scopes.
 *
 * @property int $id
 * @property int $role_id
 * @property int $membership_id
 * @property int $access_scope_id
 * @property ?int $assigned_by
 * @property-read Role $role
 */
class RoleAssignment extends Model
{
    protected $fillable = ['role_id', 'membership_id', 'access_scope_id', 'assigned_by'];

    /** @return BelongsTo<Role, $this> */
    public function role(): BelongsTo
    {
        return $this->belongsTo(Role::class);
    }

    /** @return BelongsTo<Membership, $this> */
    public function membership(): BelongsTo
    {
        return $this->belongsTo(Membership::class);
    }
}
