<?php

namespace App\Platform\Access\Actions;

use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Access\PermissionResolver;
use App\Platform\Identity\Enums\MembershipStatus;
use Illuminate\Validation\ValidationException;

/**
 * The two rules that keep role management safe (decision 46):
 * nobody grants what they do not hold, and nobody removes the last role manager.
 */
final class AccessGuard
{
    public const MANAGE = 'access.role.manage';

    public function __construct(private readonly PermissionResolver $resolver) {}

    /**
     * @param  list<string>  $permissions  permissions being given or taken away
     *
     * @throws ValidationException
     */
    public function mayGrant(array $permissions, string $field = 'permissions'): void
    {
        // A permission of a module that is off here counts if the person's own roles hold it (decision 96).
        $missing = array_values(array_diff($permissions, $this->resolver->grantable()));

        if ($missing !== []) {
            throw ValidationException::withMessages([$field => __('access.cannot_grant', ['permissions' => implode(', ', $missing)])]);
        }
    }

    /** People in this scope who can manage roles through roles of this scope. */
    public function managers(int $scopeId): int
    {
        return RoleAssignment::query()
            ->where('access_scope_id', $scopeId)
            ->whereHas('role.permissions', fn ($q) => $q->where('name', self::MANAGE))
            ->whereHas('membership', fn ($q) => $q->where('status', MembershipStatus::Active->value))
            ->distinct()
            ->count('membership_id');
    }

    /** @throws ValidationException */
    public function keepsAManager(int $scopeId, int $before, string $field): void
    {
        if ($before > 0 && $this->managers($scopeId) === 0) {
            throw ValidationException::withMessages([$field => __('access.last_manager')]);
        }
    }
}
