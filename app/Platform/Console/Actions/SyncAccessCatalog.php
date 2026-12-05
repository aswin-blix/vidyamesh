<?php

namespace App\Platform\Console\Actions;

use App\Platform\Access\Models\Permission;
use App\Platform\Access\PermissionRegistry;
use App\Platform\Plans\Enums\FeatureKind;
use App\Platform\Plans\Models\Feature;
use App\Platform\Plans\Models\Plan;
use App\Platform\Plans\Models\PlanFeature;
use App\Platform\Plans\PlanFeatureRegistry;
use App\Platform\Tenancy\Models\AccessScope;
use Illuminate\Support\Facades\DB;

/**
 * Makes the database match the code: the permission catalogue from the
 * permissions.php files, the plan feature catalogue from the plan_features.php
 * files (decision 73), and the default roles of every scope from the templates.
 * Safe to run any number of times; runs on every deploy.
 */
class SyncAccessCatalog
{
    public function __construct(
        private readonly PermissionRegistry $registry,
        private readonly CopyRoleTemplates $copy,
        private readonly PlanFeatureRegistry $features,
    ) {}

    /** @return array{permissions: int, removed: int, roles_added: int, roles_updated: int, features: int} */
    public function handle(bool $withRoles = true): array
    {
        $removed = $this->syncPermissions();
        $this->syncFeatures();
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
            'features' => count($this->features->all()),
        ];
    }

    /**
     * The `features` table follows the code. A feature the code no longer declares is marked
     * removed, not deleted, so plans that used it still read correctly. Every plan gets a row
     * for each feature, with the feature's default, so a plan never relies on a missing row.
     */
    private function syncFeatures(): void
    {
        DB::connection('platform')->transaction(function (): void {
            $declared = $this->features->all();

            foreach ($declared as $key => $definition) {
                Feature::on('platform')->updateOrCreate(['key' => $key], [
                    'module' => $definition['module'],
                    'kind' => $definition['kind'],
                    'removed_at' => null,
                ]);
            }

            Feature::on('platform')->whereNotIn('key', array_keys($declared))->whereNull('removed_at')->update(['removed_at' => now()]);

            $features = Feature::on('platform')->whereNull('removed_at')->get();
            Plan::on('platform')->orderBy('id')->each(function (Plan $plan) use ($features, $declared): void {
                $present = PlanFeature::on('platform')->where('plan_id', $plan->id)->pluck('feature_id')->all();

                foreach ($features->whereNotIn('id', $present) as $feature) {
                    $default = $declared[$feature->key]['default'];
                    PlanFeature::on('platform')->create([
                        'plan_id' => $plan->id,
                        'feature_id' => $feature->id,
                        'enabled' => $feature->kind === FeatureKind::Flag ? (bool) $default : true,
                        'limit_value' => $feature->kind === FeatureKind::Limit ? $default : null,
                    ]);
                }
            });
        });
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
