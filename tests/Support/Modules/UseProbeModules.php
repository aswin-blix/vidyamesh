<?php

namespace Tests\Support\Modules;

use App\Platform\Access\PermissionRegistry;
use App\Platform\Access\PermissionResolver;
use App\Platform\Console\Actions\SyncAccessCatalog;
use App\Platform\Modules\ModuleRegistry;
use App\Platform\Modules\Modules;
use App\Platform\Plans\PlanFeatureRegistry;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Tests\Support\Modules\Probe\ProbeServiceProvider;

/**
 * Two test-only modules (decision 80), since no optional module is built yet: `probe`, which
 * owns the audit log's permission, a route with no permission, a part `probe_extras`, and a
 * provider that declares scheduled work, listeners and a contract;
 * and `probe_extra`, which requires `probe`.
 */
trait UseProbeModules
{
    protected function useProbeModules(): void
    {
        $folders = [...(new ModuleRegistry)->folders(), base_path('tests/Support/Modules/Probe'), base_path('tests/Support/Modules/ProbeExtra')];
        $modules = new ModuleRegistry($folders);
        app()->instance(ModuleRegistry::class, $modules);
        app()->forgetInstance(PlanFeatureRegistry::class);

        $files = array_values(array_filter((new PermissionRegistry(null, $modules))->files(), fn (string $file) => ! str_ends_with($file, 'Audit/permissions.php')));
        app()->instance(PermissionRegistry::class, new PermissionRegistry($files, $modules));
        app()->forgetInstance(PermissionResolver::class);
        app()->forgetInstance(Modules::class);
        app(SyncAccessCatalog::class)->handle();
        app()->register(ProbeServiceProvider::class, true);
        // Its command must be in the console even if the console started before it was added.
        app(ConsoleKernel::class)->setArtisan(null);
    }

    /** Switch a module on or off in a school, as the school's administrator will. */
    protected function switchModule(School $school, string $key, bool $on = true, ?int $userId = null): void
    {
        app(Tenancy::class)->run(
            TenantContext::school($school->organization_id, $school->id, userId: $userId),
            fn () => $on ? app(Modules::class)->switchOn($key) : app(Modules::class)->switchOff($key, 'Not used this year'),
        );
    }
}
