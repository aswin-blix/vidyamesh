<?php

namespace App\Platform\Access\Policies;

use App\Platform\Access\CurrentScope;
use App\Platform\Access\PermissionResolver;
use App\Platform\Identity\Models\User;

/**
 * Base for every policy. A permission says what kind of thing a person may do;
 * the policy then decides which records (docs/architecture/08, section 1).
 *
 * Policies never trust IDs from the request: the current scope comes from the
 * tenant context, and row-level security has already hidden other tenants' rows.
 */
abstract class Policy
{
    protected function holds(User $user, string $permission): bool
    {
        return $user->can($permission);
    }

    /** The access scope of the current context: this school, this organization, or the platform. */
    protected function currentScopeId(): ?int
    {
        return app(CurrentScope::class)->get()?->id;
    }

    protected function resolver(): PermissionResolver
    {
        return app(PermissionResolver::class);
    }
}
