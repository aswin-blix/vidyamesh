<?php

namespace App\Platform\Console\Actions;

use App\Platform\Access\Models\Role;
use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Identity\Models\Membership;
use InvalidArgumentException;

/**
 * Gives a membership default roles by template key: the first School Admin of a
 * new school, a Group Admin, platform staff. Schools use the access API instead.
 */
class AssignRoles
{
    /** @param  list<string>  $templateKeys */
    public function handle(Membership $membership, array $templateKeys): void
    {
        foreach ($templateKeys as $key) {
            $role = Role::on('platform')
                ->where('access_scope_id', $membership->access_scope_id)
                ->where('template_key', $key)
                ->first() ?? throw new InvalidArgumentException("This scope has no [{$key}] role.");

            RoleAssignment::on('platform')->firstOrCreate([
                'role_id' => $role->id,
                'membership_id' => $membership->id,
            ], ['access_scope_id' => $membership->access_scope_id]);
        }
    }
}
