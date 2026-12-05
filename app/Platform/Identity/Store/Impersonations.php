<?php

namespace App\Platform\Identity\Store;

use App\Platform\Audit\AuditLogger;
use App\Platform\Identity\Enums\ImpersonationEnd;
use App\Platform\Identity\Enums\MembershipStatus;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Tenancy\Models\School;
use App\Platform\Tenancy\Tenancy;
use App\Platform\Tenancy\TenantContext;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Support sessions: Vidyamesh staff signed in as a school user (decision 76). The only code
 * that writes `impersonations`. Start and end go to the platform's audit log and the school's.
 */
final class Impersonations
{
    public const MINUTES = [15, 30, 60];

    public function __construct(
        private readonly UserDirectory $users,
        private readonly DeviceRegistry $devices,
        private readonly AuditLogger $audit,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * The people who can enter a school, and so can be signed in as: its own members and the
     * organization's. Platform staff are left out.
     *
     * @return Collection<int, Membership>
     */
    public function peopleIn(School $school): Collection
    {
        $staff = $this->platformStaffIds();

        return Membership::on('platform')->with(['user', 'roles'])
            ->where('status', MembershipStatus::Active->value)
            ->where('organization_id', $school->organization_id)
            ->where(fn (Builder $q) => $q->where('school_id', $school->id)
                ->orWhere(fn (Builder $o) => $o->whereNull('school_id')->where('member_type', MemberType::Organization->value)))
            ->whereNotIn('user_id', $staff)
            ->get()
            ->filter(fn (Membership $m) => $m->user !== null && $m->user->isActive())
            ->sortBy(fn (Membership $m) => mb_strtolower((string) $m->user?->name))
            ->values()
            ->toBase();
    }

    public function start(User $staff, School $school, string $membershipId, string $reason, int $minutes, ?string $ip): Impersonation
    {
        if (! in_array($minutes, self::MINUTES, true)) {
            throw ValidationException::withMessages(['minutes' => __('auth.impersonation.minutes')]);
        }

        $school->loadMissing('organization');
        if (! $school->status->isReachable() || $school->organization === null || ! $school->organization->status->isReachable()) {
            throw ValidationException::withMessages(['school' => __('auth.impersonation.school_closed')]);
        }

        $membership = $this->peopleIn($school)->firstWhere('ulid', $membershipId);
        if ($membership === null || $membership->user_id === $staff->id) {
            throw ValidationException::withMessages(['membership' => __('auth.impersonation.person')]);
        }

        $now = CarbonImmutable::now('UTC');
        $session = (new Impersonation)->setConnection('platform');
        $session->forceFill([
            'organization_id' => $school->organization_id,
            'school_id' => $school->id,
            'impersonator_id' => $staff->id,
            'user_id' => $membership->user_id,
            'membership_id' => $membership->id,
            'reason' => $reason,
            'started_at' => $now,
            'expires_at' => $now->addMinutes($minutes),
            'ip' => $ip,
        ])->save();

        $this->recordBoth($session, 'impersonation.started', ['as' => $membership->user?->name, 'school' => $school->name, 'minutes' => $minutes, 'until' => $session->expires_at->toIso8601String()], $reason);

        return $session;
    }

    /** The browser the session runs in, so ending the session signs it out. */
    public function attachDevice(Impersonation $session, UserDevice $device): void
    {
        $session->forceFill(['user_device_id' => $device->id])->save();
    }

    /** A session that may still be used. One whose time is up is closed here and null returned. */
    public function running(int $id): ?Impersonation
    {
        $session = Impersonation::on('platform')->find($id);

        if ($session === null || $session->ended_at !== null) {
            return null;
        }

        if (! $session->isRunning()) {
            $this->end($session, ImpersonationEnd::Expired);

            return null;
        }

        return $session;
    }

    public function find(int $id): ?Impersonation
    {
        return Impersonation::on('platform')->find($id);
    }

    public function findByPublicId(string $ulid): ?Impersonation
    {
        return Impersonation::on('platform')->where('ulid', $ulid)->first();
    }

    /** Ends a running session and signs its browser out. Ending one already ended changes nothing. */
    public function end(Impersonation $session, ImpersonationEnd $how): void
    {
        if ($session->ended_at !== null) {
            return;
        }

        $session->forceFill(['ended_at' => CarbonImmutable::now('UTC'), 'end_reason' => $how])->save();

        if ($session->user_device_id !== null) {
            $user = $this->users->find($session->user_id);
            $device = $user === null ? null : $this->devices->active($session->user_device_id, $user);
            if ($device !== null) {
                $this->devices->revoke($device);
            }
        }

        $this->recordBoth($session, 'impersonation.ended', ['how' => $how->value]);
    }

    /** Closes sessions whose time ran out without anyone coming back to them. */
    public function closeExpired(): int
    {
        $expired = Impersonation::on('platform')->whereNull('ended_at')->where('expires_at', '<=', CarbonImmutable::now('UTC'))->get();
        $expired->each(fn (Impersonation $session) => $this->end($session, ImpersonationEnd::Expired));

        return $expired->count();
    }

    /**
     * Every school's sessions, newest first, for the console.
     *
     * @return Collection<int, Impersonation>
     */
    public function recent(int $limit = 50): Collection
    {
        $this->closeExpired();

        return Impersonation::on('platform')->with(['impersonator', 'user'])->orderByDesc('started_at')->orderByDesc('id')->limit($limit)->get()->toBase();
    }

    /** @return list<int> */
    private function platformStaffIds(): array
    {
        return array_values($this->users->platformStaff()->map(fn (User $u) => $u->id)->all());
    }

    /**
     * The same entry in the platform's log (the staff member's action) and the school's own log
     * (the school sees who came in as whom).
     *
     * @param  array<string, mixed>  $values
     */
    private function recordBoth(Impersonation $session, string $event, array $values, ?string $reason = null): void
    {
        $label = $this->users->find($session->impersonator_id)?->name.' → '.$this->users->find($session->user_id)?->name;

        $this->tenancy->run(TenantContext::platform($session->impersonator_id),
            fn () => $this->audit->record($event, $session, null, $values, $reason, label: $label));
        $this->tenancy->run(TenantContext::school($session->organization_id, $session->school_id)->withUser($session->user_id, $session->impersonator_id),
            fn () => $this->audit->record($event, $session, null, $values, $reason, label: $label));
    }
}
