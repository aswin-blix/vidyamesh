<?php

namespace App\Platform\Console\Actions;

use App\Platform\Access\Models\Permission;
use App\Platform\Access\PermissionRegistry;
use App\Platform\Tenancy\Models\AccessScope;
use Illuminate\Support\Facades\DB;

/**
 * Makes the database match the code: the permission catalogue from the
 * permissions.php files, and the default roles of every scope from the
 * templates. Safe to run any number of times; runs on every deploy.
 */
class SyncAccessCatalog
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly CopyRoleTemplates $copy,
    ) {}

    /** @return array{permissions: int, removed: int, roles_added: int, roles_updated: int} */
    public function handle(bool $withRoles = true): array
    {
        $removed = $this->syncPermissions();
        $added = 0;
        $updated = 0;

        if ($withRoles) {
            AccessScope::on('platform')->orderBy('id')->each(function (AccessScope $scope) use (&$added, &$updated): void {
                $result = $this->copy->handle($scope);
                $added += $result['added'];
                $updated += $result['updated'];
            });
        }

        return [
            'permissions' => count($this->registry->all()),
            'removed' => $removed,
            'roles_added' => $added,
            'roles_updated' => $updated,
        ];
    }

    private function syncPermissions(): int
    {
        return DB::connection('platform')->transaction(function (): int {
            foreach ($this->registry->all() as $name => $definition) {
                Permission::on('platform')->updateOrCreate(['name' => $name], [
                    'module' => $definition['module'],
                    'is_sensitive' => $definition['sensitive'],
                    'levels' => array_map(fn ($level) => $level->value, $definition['levels']),
                ]);
            }

            // A permission the code no longer defines is taken out of every role, then removed.
            $gone = Permission::on('platform')->whereNotIn('name', array_keys($this->registry->all()))->get();

            foreach ($gone as $permission) {
                $permission->roles()->detach();
                $permission->delete();
            }

            return $gone->count();
        });
    }
}
