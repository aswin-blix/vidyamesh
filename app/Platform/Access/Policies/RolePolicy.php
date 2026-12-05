<?php

namespace App\Platform\Access\Policies;

use App\Platform\Access\Models\Role;
use App\Platform\Identity\Models\User;

/**
 * Roles: anyone with access.role.view sees the roles here; access.role.manage
 * changes only roles that belong to this scope. A school sees its
 * organization's roles but cannot change them.
 */
class RolePolicy extends Policy
{
    public function viewAny(User $user): bool
    {
        return $this->holds($user, 'access.role.view');
    }

    public function view(User $user, Role $role): bool
    {
        return $this->holds($user, 'access.role.view');
    }

    public function create(User $user): bool
    {
        return $this->holds($user, 'access.role.manage');
    }

    public function update(User $user, Role $role): bool
    {
        return $this->holds($user, 'access.role.manage') && $role->access_scope_id === $this->currentScopeId();
    }

    /** Default roles stay; a school's own role goes only when nobody holds it. */
    public function delete(User $user, Role $role): bool
    {
        return $this->update($user, $role)
            && ! $role->isFromTemplate()
            && ! $role->assignments()->exists();
    }
}
