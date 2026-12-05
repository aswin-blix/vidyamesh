<?php

namespace App\Platform\Approvals;

use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Approvals\Models\ApprovalDelegation;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Tenancy\Tenancy;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Who can act for a step: the people holding a role here (through this school's memberships
 * or the organization's), and anyone standing in for them today.
 */
final class Approvers
{
    public const TIMEZONE = 'Asia/Kolkata';

    public function __construct(private readonly Tenancy $tenancy) {}

    /** @return list<int> user IDs holding the role here, through an active membership */
    public function holdersOf(int $roleId): array
    {
        /** @var list<int> $ids */
        $ids = $this->activeAssignments()
            ->where('role_id', $roleId)
            ->join('memberships', 'memberships.id', '=', 'role_assignments.membership_id')
            ->distinct()
            ->pluck('memberships.user_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return $ids;
    }

    /**
     * @param  list<int>  $userIds
     * @return list<int> role IDs held here by any of these people
     */
    public function rolesOf(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        /** @var list<int> $ids */
        $ids = $this->activeAssignments()
            ->whereHas('membership', fn ($query) => $query->whereIn('user_id', $userIds))
            ->distinct()
            ->pluck('role_id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();

        return $ids;
    }

    /** @return list<int> people who have made this person their stand-in for today */
    public function delegatorsFor(int $userId): array
    {
        $today = $this->today();

        /** @var list<int> $ids */
        $ids = ApprovalDelegation::query()
            ->where('delegate_id', $userId)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->pluck('delegator_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $ids;
    }

    /**
     * @param  list<int>  $userIds
     * @return list<int> people standing in for any of these people today
     */
    public function delegatesFor(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        $today = $this->today();

        /** @var list<int> $ids */
        $ids = ApprovalDelegation::query()
            ->whereIn('delegator_id', $userIds)
            ->whereDate('starts_on', '<=', $today)
            ->whereDate('ends_on', '>=', $today)
            ->pluck('delegate_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        return $ids;
    }

    /** Today in India: delegations are by calendar day. */
    public function today(): string
    {
        return CarbonImmutable::now(self::TIMEZONE)->toDateString();
    }

    /** @return Builder<RoleAssignment> */
    private function activeAssignments(): Builder
    {
        $context = $this->tenancy->require();

        return RoleAssignment::query()->whereHas('membership', function ($query) use ($context): void {
            $query->where('status', MembershipStatus::Active->value)
                ->where(fn ($where) => $where->where('school_id', $context->schoolId)
                    ->orWhere(fn ($organization) => $organization->whereNull('school_id')->where('organization_id', $context->organizationId)));
        });
    }
}
