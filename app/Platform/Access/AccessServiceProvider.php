<?php

namespace App\Platform\Access;

use App\Platform\Access\Models\Role;
use App\Platform\Access\Policies\RolePolicy;
use App\Platform\Audit\AuditSubjects;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AccessServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(PermissionRegistry::class);
        $this->app->singleton(RoleTemplates::class);
        // Per request or job: who is acting, and what they may do.
        $this->app->scoped(ActiveMembership::class);
        $this->app->scoped(PermissionResolver::class);
        $this->app->scoped(CurrentScope::class);
    }

    public function boot(): void
    {
        // A permission name (`can:access.role.view`, `$user->can('access.role.view')`) is
        // answered by the resolver. Anything else falls through to the policies, which
        // decide which records (docs/architecture/08, section 1).
        Gate::before(function (User $user, string $ability): ?bool {
            if (! $this->app->make(PermissionRegistry::class)->has($ability)) {
                return null;
            }

            return $this->app->make(PermissionResolver::class)->has($ability) ? true : false;
        });

        Gate::policy(Role::class, RolePolicy::class);

        // Records whose history the audit log can show.
        AuditSubjects::register('role', Role::class);
        AuditSubjects::register('membership', Membership::class);
    }
}
