<?php

namespace App\Platform\Access;

use App\Platform\Access\Models\Permission;
use App\Platform\Access\Models\Role;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Membership;
use App\Platform\Modules\Modules;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Tenancy;

/**
 * What the signed-in person may do here (docs/architecture/03, section 8; decision 44).
 *
 * In a school: the roles of the active membership, plus the person's roles in
 * the school's organization. In an organization: the organization roles.
 * On the admin host: the platform roles.
 *
 * Runs on the tenant connection, so row-level security still decides which
 * roles can be seen. Worked out once per request (decision 47). During a support
 * session, permissions declared `'impersonation' => false` are left out (decision 76).
 * The permissions of a module that is off here are left out too (decision 80), which closes
 * its routes, policies, menu entries and buttons together.
 */
final class PermissionResolver
{
    /** @var array<int, array{permissions: list<string>, two_factor: bool}> */
    private array $memo = [];

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly ActiveMembership $active,
        private readonly PermissionRegistry $registry,
        private readonly Modules $modules,
    ) {}

    public function has(string $permission): bool
    {
        return in_array($permission, $this->permissions(), true);
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $membership = $this->active->get();

        return $membership === null ? [] : $this->resolve($membership)['permissions'];
    }

    /**
     * What the person may give others in a role: what they hold, and what their own roles would
     * give them in a module or part that is off here. Giving a role with such a permission grants
     * nothing until it is switched on, and then nothing the giver would not hold too. What support
     * may not do during a support session is never among them.
     *
     * @return list<string>
     */
    public function grantable(): array
    {
        $membership = $this->active->get();

        return $membership === null ? [] : $this->resolve($membership, switchedOff: true)['permissions'];
    }

    /** Whether any role the person holds here requires two-step sign-in. */
    public function requiresTwoFactor(): bool
    {
        $membership = $this->active->get();

        return $membership !== null && $this->resolve($membership)['two_factor'];
    }

    /**
     * For a membership other than the active one: just after sign-in, or a switch.
     *
     * @return array{permissions: list<string>, two_factor: bool}
     */
    public function describe(Membership $membership): array
    {
        return $this->resolve($membership);
    }

    /** @return array{permissions: list<string>, two_factor: bool} */
    private function resolve(Membership $membership, bool $switchedOff = false): array
    {
        $context = $this->tenancy->current();

        if ($context === null) {
            return ['permissions' => [], 'two_factor' => false];
        }

        $resolved = $this->memo[$membership->id] ??= $this->load($this->membershipIds($membership));

        // Support signed in as this person does not get what they must not do for them (decision 76).
        if ($context->isImpersonated()) {
            $resolved['permissions'] = array_values(array_diff($resolved['permissions'], $this->registry->blockedWhileImpersonating()));
        }

        if ($switchedOff) {
            return $resolved;
        }

        $switched = $this->registry->switched();
        $resolved['permissions'] = array_values(array_filter(
            $resolved['permissions'],
            fn (string $name) => ! isset($switched[$name]) || $this->modules->enabled($switched[$name]),
        ));

        return $resolved;
    }

    /**
     * @param  list<int>  $membershipIds
     * @return array{permissions: list<string>, two_factor: bool}
     */
    private function load(array $membershipIds): array
    {
        $holds = fn ($query) => $query->whereIn('membership_id', $membershipIds);

        $permissions = Permission::query()
            ->whereHas('roles.assignments', $holds)
            ->orderBy('name')
            ->pluck('name')
            ->all();

        $twoFactor = Role::query()
            ->where('requires_two_factor', true)
            ->whereHas('assignments', $holds)
            ->exists();

        return ['permissions' => array_values($permissions), 'two_factor' => $twoFactor];
    }

    /** @return list<int> */
    private function membershipIds(Membership $membership): array
    {
        $context = $this->tenancy->require();
        $ids = [$membership->id];

        // Organization roles apply inside every school of the organization.
        if ($context->scope === ScopeLevel::School && $membership->member_type !== MemberType::Organization) {
            $organizationMembership = Membership::query()
                ->where('user_id', $membership->user_id)
                ->where('organization_id', $context->organizationId)
                ->whereNull('school_id')
                ->where('member_type', MemberType::Organization->value)
                ->where('status', MembershipStatus::Active->value)
                ->value('id');

            if (is_int($organizationMembership)) {
                $ids[] = $organizationMembership;
            }
        }

        return $ids;
    }
}
