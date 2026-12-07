<?php

namespace App\Platform\Identity\Store;

use App\Platform\Access\Models\Role;
use App\Platform\Access\Models\RoleAssignment;
use App\Platform\Access\RoleTemplates;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Exceptions\StaffSignInRefused;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Models\AccessScope;
use App\Platform\Tenancy\Models\Domain;
use App\Platform\Tenancy\Models\Organization;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\TenantContext;
use App\Support\Phone;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * People and their memberships, across all tenants. The one place that looks
 * a person up by mobile number or email, and that knows where they may enter.
 */
final class UserDirectory
{
    /**
     * People's names by user ID, for showing who did something (decision 92). Unknown IDs are left out.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function names(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return User::on('platform')->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($name) => (string) $name)->all();
    }

    /** A mobile number becomes +91XXXXXXXXXX, an email is lowercased. Null if it is neither. */
    public static function normalizeLogin(string $login): ?string
    {
        $login = trim($login);

        if (str_contains($login, '@')) {
            return filter_var($login, FILTER_VALIDATE_EMAIL) === false ? null : strtolower($login);
        }

        return Phone::normalize($login);
    }

    public function findByLogin(string $login): ?User
    {
        $normalized = self::normalizeLogin($login);

        if ($normalized === null) {
            return null;
        }

        return User::on('platform')
            ->where(str_contains($normalized, '@') ? 'email' : 'mobile', $normalized)
            ->first();
    }

    public function find(int $id): ?User
    {
        return User::on('platform')->find($id);
    }

    public function create(string $name, ?string $mobile = null, ?string $email = null, ?string $password = null): User
    {
        $mobile = $mobile === null ? null : (Phone::normalize($mobile) ?? throw new InvalidArgumentException('Not a valid Indian mobile number.'));
        $email = $email === null ? null : strtolower(trim($email));

        $user = (new User)->setConnection('platform');
        $user->forceFill([
            'name' => $name,
            'mobile' => $mobile,
            'email' => $email,
            'password' => $password,
            'password_changed_at' => $password === null ? null : now(),
        ])->save();

        return $user;
    }

    public function grant(User $user, MemberType $type, ?Organization $organization = null, ?School $school = null, ?int $memberId = null): Membership
    {
        $scope = AccessScope::on('platform')
            ->when($type === MemberType::Platform, fn ($q) => $q->where('level', ScopeLevel::Platform->value))
            ->when($type === MemberType::Organization, fn ($q) => $q->where('level', ScopeLevel::Organization->value)->where('organization_id', $organization?->id))
            ->when(! in_array($type, [MemberType::Platform, MemberType::Organization], true), fn ($q) => $q->where('level', ScopeLevel::School->value)->where('school_id', $school?->id))
            ->firstOrFail();

        $membership = Membership::on('platform')->create([
            'user_id' => $user->id,
            'organization_id' => $scope->organization_id,
            'school_id' => $scope->school_id,
            'access_scope_id' => $scope->id,
            'member_type' => $type,
            'member_id' => $memberId,
            'status' => MembershipStatus::Active,
        ]);

        // Guardians and students hold their role by being what they are (role_templates.php, assign_to).
        $automatic = app(RoleTemplates::class)->automaticFor($type);
        $role = $automatic === null ? null : Role::on('platform')
            ->where('access_scope_id', $scope->id)
            ->where('template_key', $automatic)
            ->first();

        if ($role !== null) {
            RoleAssignment::on('platform')->create([
                'role_id' => $role->id,
                'membership_id' => $membership->id,
                'access_scope_id' => $scope->id,
            ]);
        }

        return $membership;
    }

    /**
     * A sign-in for a member of a school's staff (decision 103): the person with this mobile
     * number or email (one person for all their schools and roles), or a new one, and their staff
     * membership of the school, linked to the staff record. A membership they had before (ended,
     * or not yet linked) is used again.
     *
     * @throws StaffSignInRefused when the number and the email are two people's, or the person's staff membership is another record's
     */
    public function staffMembership(int $schoolId, string $name, ?string $mobile, ?string $email, int $staffId): Membership
    {
        $school = School::on('platform')->findOrFail($schoolId);
        $byMobile = $mobile === null ? null : $this->findByLogin($mobile);
        $byEmail = $email === null ? null : $this->findByLogin($email);
        if ($byMobile !== null && $byEmail !== null && $byMobile->id !== $byEmail->id) {
            throw new StaffSignInRefused(StaffSignInRefused::TWO_PEOPLE);
        }
        $user = $byMobile ?? $byEmail ?? $this->create($name, $mobile, $email);

        $membership = Membership::on('platform')->where('user_id', $user->id)->where('school_id', $school->id)
            ->where('member_type', MemberType::Staff->value)->orderByDesc('id')->first();
        if ($membership === null) {
            return $this->grant($user, MemberType::Staff, school: $school, memberId: $staffId);
        }
        if ($membership->member_id !== null && $membership->member_id !== $staffId) {
            throw new StaffSignInRefused(StaffSignInRefused::LINKED_ELSEWHERE);
        }
        $membership->forceFill(['member_id' => $staffId, 'status' => MembershipStatus::Active])->save();

        return $membership;
    }

    /** The staff membership linked to a staff record of the school, active or ended. */
    public function staffMembershipFor(int $schoolId, int $staffId): ?Membership
    {
        return Membership::on('platform')->with('user')->where('school_id', $schoolId)
            ->where('member_type', MemberType::Staff->value)->where('member_id', $staffId)->orderByDesc('id')->first();
    }

    /** Ends a membership: the person no longer enters through it; their roles are kept for the record. */
    public function endMembership(Membership $membership): void
    {
        $membership->forceFill(['status' => MembershipStatus::Ended])->save();
    }

    /**
     * Every place this person may enter right now: active memberships in
     * organizations and schools that are open.
     *
     * @return Collection<int, Membership>
     */
    public function memberships(User $user): Collection
    {
        return Membership::on('platform')
            ->where('user_id', $user->id)
            ->where('status', MembershipStatus::Active->value)
            ->with(['school', 'organization'])
            ->orderBy('id')
            ->get()
            ->filter(fn (Membership $m): bool => ($m->organization === null || $m->organization->status->isReachable())
                && ($m->school === null || $m->school->status->isReachable()))
            // The most recently used first; never-used ones after, in the order they were given.
            ->sortByDesc(fn (Membership $m): int => $m->last_used_at?->getTimestamp() ?? 0)
            ->values();
    }

    /**
     * The memberships that let this person into the given workspace.
     * A school is open to its own members and to organization-level members.
     *
     * @return Collection<int, Membership>
     */
    public function membershipsIn(User $user, TenantContext $context): Collection
    {
        return $this->memberships($user)->filter(fn (Membership $m): bool => match ($context->scope) {
            ScopeLevel::Platform => $m->member_type === MemberType::Platform,
            ScopeLevel::Organization => $m->member_type === MemberType::Organization && $m->organization_id === $context->organizationId,
            ScopeLevel::School => $m->organization_id === $context->organizationId
                && ($m->school_id === $context->schoolId || $m->member_type === MemberType::Organization),
        })->values();
    }

    /**
     * Vidyamesh's own staff: everyone with an active platform membership, by name.
     *
     * @return Collection<int, User>
     */
    public function platformStaff(): Collection
    {
        $ids = Membership::on('platform')->where('member_type', MemberType::Platform->value)
            ->where('status', MembershipStatus::Active->value)->pluck('user_id');

        return User::on('platform')->whereIn('id', $ids)->orderBy('name')->get();
    }

    public function schoolByPublicId(string $ulid): ?School
    {
        return School::on('platform')->where('ulid', $ulid)->first();
    }

    /** The address a membership is used at, or null if it has none (for example the platform). */
    public function hostFor(Membership $membership): ?string
    {
        if ($membership->member_type === MemberType::Platform) {
            return config('tenancy.admin_subdomain').'.'.config('tenancy.base_domain');
        }

        return Domain::on('platform')
            ->where('organization_id', $membership->organization_id)
            ->when(
                $membership->school_id === null,
                fn ($q) => $q->whereNull('school_id'),
                fn ($q) => $q->where('school_id', $membership->school_id),
            )
            ->whereNotNull('verified_at')
            ->orderByDesc('is_primary')
            ->orderBy('id')
            ->value('host');
    }

    public function touch(Membership $membership): void
    {
        Membership::on('platform')->whereKey($membership->id)->update(['last_used_at' => now()]);
    }

    public function contextFor(Membership $membership): TenantContext
    {
        return match (true) {
            $membership->member_type === MemberType::Platform => TenantContext::platform(),
            $membership->school_id === null => TenantContext::organization((int) $membership->organization_id),
            default => TenantContext::school((int) $membership->organization_id, $membership->school_id),
        };
    }
}
