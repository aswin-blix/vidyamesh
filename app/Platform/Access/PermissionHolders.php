<?php

namespace App\Platform\Access;

use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Tenancy\Tenancy;

/**
 * Who holds a permission here: active memberships of this school, and of its organization,
 * whose roles include it. Used to tell the right people about something (a wallet running
 * out, a step nobody can approve), never to decide what someone may do.
 */
final class PermissionHolders
{
    public function __construct(private readonly Tenancy $tenancy) {}

    /** @return list<int> membership IDs */
    public function memberships(string $permission): array
    {
        $context = $this->tenancy->require();

        /** @var list<int> $ids */
        $ids = RoleAssignment::query()
            ->whereHas('role.permissions', fn ($query) => $query->where('name', $permission))
            ->whereHas('membership', function ($query) use ($context): void {
                $query->where('status', MembershipStatus::Active->value)
                    ->where(fn ($where) => $where->where('school_id', $context->schoolId)
                        ->orWhere(fn ($organization) => $organization->whereNull('school_id')->where('organization_id', $context->organizationId)));
            })
            ->distinct()
            ->pluck('membership_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return $ids;
    }
}
