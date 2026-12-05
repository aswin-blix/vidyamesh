<?php

namespace App\Platform\Access\Actions;

use App\Platform\Access\Models\Role;
use App\Platform\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;

/** Deletes a school's own role. Who held it loses it. Default roles are never deleted (RolePolicy). */
final class DeleteRole
{
    public function __construct(private readonly AuditLogger $audit) {}

    public function handle(Role $role): void
    {
        DB::transaction(function () use ($role): void {
            $old = [
                'name' => $role->name,
                'permissions' => $role->load('permissions')->permissionNames(),
                'members' => $role->assignments()->count(),
            ];

            $role->delete();

            $this->audit->record(event: 'role.deleted', subject: $role, old: $old, label: $role->name);
        });
    }
}
