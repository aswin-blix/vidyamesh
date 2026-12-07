<?php

namespace App\Modules\Staff\Actions;

use App\Modules\Staff\Enums\StaffStatus;
use App\Modules\Staff\Models\Staff;
use App\Platform\Access\Actions\SetMemberRoles;
use App\Platform\Access\CurrentScope;
use App\Platform\Access\Models\Role;
use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Exceptions\StaffSignInRefused;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\PasswordResets;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * A member of staff's sign-in (decision 103): given with roles of this school, by their mobile
 * number or email, to the person who has them (one person for all their schools and roles) or a
 * new one; an invitation to choose a password, sent again on request; ended with a reason or when
 * they are relieved. Role changes follow the rule that nobody gives what they do not hold.
 */
final class StaffSignIns
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly SetMemberRoles $roles,
        private readonly PasswordResets $invitations,
        private readonly CurrentScope $scope,
        private readonly AuditLogger $audit,
    ) {}

    /** The staff membership linked to this record, active or ended. */
    public function membership(Staff $staff): ?Membership
    {
        $found = $this->users->staffMembershipFor($staff->school_id, $staff->id);

        return $found === null ? null : Membership::query()->with('roles')->find($found->id);
    }

    /** The person behind a membership, read from the identity store (decision 37). */
    public function person(Membership $membership): ?User
    {
        return $this->users->find($membership->user_id);
    }

    /** @param  list<string>  $roleIds  public IDs of this school's roles */
    public function give(Staff $staff, array $roleIds, User $actor): Membership
    {
        if ($staff->status !== StaffStatus::Active) {
            throw ValidationException::withMessages(['staff' => __('staff.relieved_unchanged', ['name' => $staff->full_name])]);
        }
        if ($staff->mobile === null && $staff->email === null) {
            throw ValidationException::withMessages(['staff' => __('staff.sign_in.contact_needed', ['name' => $staff->full_name])]);
        }
        $scope = $this->scope->get() ?? abort(404);
        $roles = Role::query()->where('access_scope_id', $scope->id)->whereIn('ulid', $roleIds)->get();
        if ($roleIds === [] || $roles->count() !== count(array_unique($roleIds))) {
            throw ValidationException::withMessages(['roles' => __('staff.sign_in.roles_needed')]);
        }

        $membership = DB::transaction(function () use ($staff, $roles, $scope, $actor) {
            try {
                $created = $this->users->staffMembership($staff->school_id, $staff->full_name, $staff->mobile, $staff->email, $staff->id);
            } catch (StaffSignInRefused $refused) {
                throw ValidationException::withMessages(['staff' => __("staff.sign_in.{$refused->reason}", ['name' => $staff->full_name])]);
            }
            $membership = Membership::query()->findOrFail($created->id);
            $this->roles->handle($scope, $membership, $roles->toBase(), $actor);
            $this->audit->record('staff.sign_in_given', $staff, new: ['roles' => $roles->pluck('name')->implode(', ')], label: $staff->auditLabel());

            return $membership;
        });
        $this->invite($membership);

        return $membership;
    }

    public function resend(Staff $staff): void
    {
        $membership = $this->membership($staff);
        if ($membership === null || $membership->status !== MembershipStatus::Active) {
            throw ValidationException::withMessages(['staff' => __('staff.sign_in.none', ['name' => $staff->full_name])]);
        }
        $this->invite($membership);
    }

    /** Ends the sign-in: they no longer enter this school. Nothing else of theirs changes. */
    public function end(Staff $staff, string $reason): void
    {
        $membership = $this->membership($staff);
        if ($membership === null || $membership->status !== MembershipStatus::Active) {
            return;
        }
        $this->users->endMembership($membership);
        $this->audit->record('staff.sign_in_ended', $staff, reason: $reason, label: $staff->auditLabel());
    }

    private function invite(Membership $membership): void
    {
        $user = $this->users->find($membership->user_id) ?? abort(404);
        $platform = $this->users->staffMembershipFor((int) $membership->school_id, (int) $membership->member_id) ?? abort(404);
        $host = $this->users->hostFor($platform) ?? request()->getHost();
        $this->invitations->sendInvitation($user, $host, (string) $platform->school?->name);
    }
}
