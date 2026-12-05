<?php

namespace App\Platform\Access\Actions;

use App\Platform\Access\Models\Role;
use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\AccessScope;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Sets which roles of this scope a member holds. */
final class SetMemberRoles
{
    public function __construct(
        private readonly AccessGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  Collection<int, Role>  $roles
     *
     * @throws ValidationException
     */
    public function handle(AccessScope $scope, Membership $membership, Collection $roles, User $actor): void
    {
        if ($roles->contains(fn (Role $role) => $role->access_scope_id !== $scope->id)) {
            throw ValidationException::withMessages(['roles' => __('access.role_elsewhere')]);
        }

        $held = $membership->roles()->where('roles.access_scope_id', $scope->id)->with('permissions')->get();
        $added = $roles->reject(fn (Role $role) => $held->contains('id', $role->id));
        $removed = $held->reject(fn (Role $role) => $roles->contains('id', $role->id));

        // Giving or taking away a role needs every permission in it.
        foreach ($added->merge($removed) as $role) {
            try {
                $this->guard->mayGrant($role->load('permissions')->permissionNames(), 'roles');
            } catch (ValidationException) {
                throw ValidationException::withMessages(['roles' => __('access.cannot_assign', ['role' => $role->name])]);
            }
        }

        if ($added->isEmpty() && $removed->isEmpty()) {
            return;
        }

        DB::transaction(function () use ($scope, $membership, $held, $roles, $added, $removed, $actor): void {
            $before = $this->guard->managers($scope->id);

            RoleAssignment::query()
                ->where('membership_id', $membership->id)
                ->whereIn('role_id', $removed->pluck('id')->all())
                ->delete();

            foreach ($added as $role) {
                RoleAssignment::query()->create([
                    'role_id' => $role->id,
                    'membership_id' => $membership->id,
                    'access_scope_id' => $scope->id,
                    'assigned_by' => $actor->id,
                ]);
            }

            $this->guard->keepsAManager($scope->id, $before, 'roles');

            $names = fn (Collection $list): array => $list->pluck('name')->sort()->values()->all();
            $this->audit->record(
                event: 'member.roles_changed',
                subject: $membership,
                old: ['roles' => $names($held)],
                new: ['roles' => $names($roles)],
                label: $membership->user?->name,
            );
        });
    }
}
