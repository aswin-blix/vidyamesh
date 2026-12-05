<?php

namespace App\Platform\Access\Http\Controllers;

use App\Platform\Access\PermissionRegistry;
use App\Platform\Access\PermissionResolver;
use App\Platform\Modules\Modules;
use Illuminate\Http\JsonResponse;

/** The permissions a role here can include, grouped by area, with whether you can give each one. */
class PermissionController extends Controller
{
    public function index(PermissionRegistry $registry, PermissionResolver $resolver, Modules $modules): JsonResponse
    {
        $level = $this->scope()->level;
        $held = $resolver->permissions();

        $groups = collect($registry->all())
            ->filter(fn (array $p, string $name) => $registry->grantableAt($name, $level))
            // A module that is off here has nothing to give; roles keep what they hold for when it returns (decision 80).
            ->filter(fn (array $p) => $p['switch'] === null || $modules->enabled($p['switch']))
            ->map(fn (array $p, string $name) => [
                'name' => $name,
                'module' => $p['module'],
                'label' => __("permissions.{$name}"),
                'sensitive' => $p['sensitive'],
                'can_grant' => in_array($name, $held, true),
            ])
            ->groupBy('module')
            ->map(fn ($items, string $module) => [
                'module' => $module,
                'label' => __("permissions.modules.{$module}"),
                'permissions' => $items->values()->all(),
            ])
            ->values();

        return response()->json(['data' => $groups]);
    }
}
