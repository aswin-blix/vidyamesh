<?php

namespace App\Platform\Console\Actions;

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Access\RoleTemplates;
use App\Platform\Tenancy\Models\AccessScope;
use Illuminate\Support\Facades\DB;

/**
 * Gives one scope its default roles, and brings unedited copies up to date.
 *
 * - A template the scope does not have yet is copied.
 * - A copy that still matches the template it was made from takes the template's
 *   current permissions. A copy the school has edited is left alone
 *   (docs/architecture/08, section 10).
 *
 * @return array{added: int, updated: int}
 */
class CopyRoleTemplates
{
    public function __construct(private readonly RoleTemplates $templates) {}

    /** @return array{added: int, updated: int} */
    public function handle(AccessScope $scope): array
    {
        $added = 0;
        $updated = 0;

        DB::connection('platform')->transaction(function () use ($scope, &$added, &$updated): void {
            $existing = Role::on('platform')
                ->where('access_scope_id', $scope->id)
                ->whereNotNull('template_key')
                ->with('permissions')
                ->get()
                ->keyBy('template_key');

            $permissionIds = Permission::on('platform')->pluck('id', 'name');
            $taken = Role::on('platform')->where('access_scope_id', $scope->id)->pluck('name')
                ->map(fn (string $existing) => mb_strtolower($existing))->all();

            foreach ($this->templates->forLevel($scope->level) as $key => $template) {
                $hash = RoleTemplates::hash($template['permissions']);
                $ids = collect($template['permissions'])->map(fn (string $name) => $permissionIds[$name])->all();

                /** @var Role|null $role */
                $role = $existing->get($key);

                if ($role === null) {
                    $role = Role::on('platform')->create([
                        'access_scope_id' => $scope->id,
                        'template_key' => $key,
                        'template_hash' => $hash,
                        'name' => $this->freeName($taken, $template['name']),
                        'description' => $template['description'],
                    ]);
                    $taken[] = mb_strtolower($role->name);

                    if ($ids !== []) {
                        $role->permissions()->attach($ids);
                    }
                    $added++;

                    continue;
                }

                $unedited = RoleTemplates::hash($role->permissionNames()) === $role->template_hash;

                if ($unedited && $role->template_hash !== $hash) {
                    $role->permissions()->sync($ids);
                    $role->forceFill(['template_hash' => $hash])->save();
                    $updated++;
                }
            }
        });

        return ['added' => $added, 'updated' => $updated];
    }

    /**
     * A school may already have its own role with a template's name.
     *
     * @param  array<string>  $taken  lower-case names already used in the scope
     */
    private function freeName(array $taken, string $name): string
    {
        $candidate = $name;

        for ($n = 2; in_array(mb_strtolower($candidate), $taken, true); $n++) {
            $candidate = "{$name} ({$n})";
        }

        return $candidate;
    }
}
