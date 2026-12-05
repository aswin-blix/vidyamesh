<?php

namespace App\Platform\Modules\Http\Middleware;

use App\Platform\Modules\Modules;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * `module:<key>`: every route of a module carries it, put there by the module's provider
 * (ModuleServiceProvider::routes), so a route cannot be left open by mistake (decision 80).
 * Runs after `member`, when the school is known.
 */
class EnsureModule
{
    public function __construct(private readonly Modules $modules) {}

    public function handle(Request $request, Closure $next, string $module): Response
    {
        if (! $this->modules->enabled($module)) {
            return response()->json(['message' => __('modules.off'), 'code' => 'module_off', 'module' => $module], 403);
        }

        return $next($request);
    }
}
