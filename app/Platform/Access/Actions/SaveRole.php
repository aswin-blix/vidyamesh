<?php

namespace App\Platform\Access\Actions;

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Access\PermissionRegistry;
use App\Platform\Audit\AuditLogger;
use App\Platform\Tenancy\Models\AccessScope;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates a school's own role, or changes any role of this scope. */
final class SaveRole
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly AccessGuard $guard,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array{name: string, description: ?string, permissions: list<string>, requires_two_factor: bool}  $data
     *
     * @throws ValidationException
     */
    public function handle(AccessScope $scope, ?Role $role, array $data): Role
    {
        $wanted = array_values(array_unique($data['permissions']));

        foreach ($wanted as $permission) {
            if (! $this->registry->has($permission) || ! $this->registry->grantableAt($permission, $scope->level)) {
                throw ValidationException::withMessages(['permissions' => __('access.permission_unknown')]);
            }
        }

        $current = $role?->permissionNames() ?? [];
        // Only what changes needs to be held: a role may keep a permission its editor lacks.
        $this->guard->mayGrant([...array_diff($wanted, $current), ...array_diff($current, $wanted)]);

        $roleId = $role?->id;
        $taken = Role::query()
            ->where('access_scope_id', $scope->id)
            ->when($roleId !== null, fn ($q) => $q->whereKeyNot($roleId))
            ->pluck('name')
            ->contains(fn (string $name) => mb_strtolower($name) === mb_strtolower(trim($data['name'])));

        if ($taken) {
            throw ValidationException::withMessages(['name' => __('access.name_taken')]);
        }

        return DB::transaction(function () use ($scope, $role, $data, $wanted): Role {
            $before = $this->guard->managers($scope->id);
            $old = $role === null ? null : self::snapshot($role);

            $role ??= new Role(['access_scope_id' => $scope->id]);
            $role->fill([
                'name' => trim($data['name']),
                'description' => $data['description'],
                'requires_two_factor' => $data['requires_two_factor'],
            ])->save();
            // Level, organization and school are filled in by the database.
            $role->refresh();

            $role->permissions()->sync(Permission::query()->whereIn('name', $wanted)->pluck('id')->all());

            $this->guard->keepsAManager($scope->id, $before, 'permissions');

            $role->load('permissions');
            $new = self::snapshot($role);

            if ($old !== $new) {
                // Only what changed, so the log reads as a list of changes.
                $changed = $old === null ? array_keys($new) : array_keys(array_filter($new, fn ($value, $key) => $old[$key] !== $value, ARRAY_FILTER_USE_BOTH));
                $this->audit->record(
                    event: $old === null ? 'role.created' : 'role.updated',
                    subject: $role,
                    old: $old === null ? null : array_intersect_key($old, array_flip($changed)),
                    new: array_intersect_key($new, array_flip($changed)),
                    label: $role->name,
                );
            }

            return $role;
        });
    }

    /** @return array{name: string, description: ?string, requires_two_factor: bool, permissions: list<string>} */
    private static function snapshot(Role $role): array
    {
        return [
            'name' => $role->name,
            'description' => $role->description,
            'requires_two_factor' => (bool) $role->requires_two_factor,
            'permissions' => $role->permissionNames(),
        ];
    }
}
