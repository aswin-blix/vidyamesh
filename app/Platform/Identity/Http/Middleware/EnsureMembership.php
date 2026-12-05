<?php

namespace App\Platform\Identity\Http\Middleware;

use App\Platform\Access\ActiveMembership;
use App\Platform\Access\PermissionResolver;
use App\Platform\Identity\Enums\ImpersonationEnd;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\ClientContext;
use App\Platform\Identity\Services\SignIn;
use App\Platform\Identity\Store\AccessToken;
use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Identity\Store\Impersonations;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Tenancy;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Runs after authentication. Decides whether this person may be here, and
 * puts them into the tenant context.
 *
 * - The session's device (or the token's) must not have been signed out.
 * - On a school, organization, or admin address: the person needs a membership there.
 * - On the mobile app's address: the X-School header names a school, and is
 *   accepted only if the person has a membership in it. Without the header
 *   there is no tenant context, and only personal routes work.
 * - Staff sessions end after two hours without use; parents' after 30 days.
 * - The platform console needs two-step sign-in turned on, and so does any role
 *   a school has marked as requiring it.
 *
 * - A support session (decision 76) stays in its one membership, carries the staff
 *   member as the impersonator, and is signed out once its time is up or it is ended.
 *
 * Routes that must work before a school is chosen, or before two-step sign-in
 * is set up, say so with `member:personal` or `member:setup`.
 */
class EnsureMembership
{
    private const STAFF_IDLE_MINUTES = 120;

    private const GUARDIAN_IDLE_MINUTES = 43200;

    public function __construct(
        private readonly Tenancy $tenancy,
        private readonly UserDirectory $users,
        private readonly DeviceRegistry $devices,
        private readonly ActiveMembership $active,
        private readonly PermissionResolver $permissions,
        private readonly Impersonations $impersonations,
    ) {}

    public function handle(Request $request, Closure $next, string ...$options): Response
    {
        /** @var User|null $user */
        $user = $request->user();

        if ($user === null) {
            abort(401);
        }

        if (! $user->isActive() || ! $this->deviceIsActive($request, $user)) {
            $this->signOut($request);
            abort(401);
        }

        $personal = in_array('personal', $options, true);
        $setup = in_array('setup', $options, true);

        $impersonation = $this->impersonation($request);
        $membership = $this->membershipFor($request, $user, $personal);

        if ($impersonation !== null && $membership?->id !== $impersonation->membership_id) {
            // The membership it was started in has gone: the session cannot continue.
            $this->impersonations->end($impersonation, ImpersonationEnd::Expired);
            $this->signOut($request);
            abort(401);
        }

        $context = $membership === null ? null : $this->users->contextFor($membership);

        if ($membership !== null && ! $this->withinIdleLimit($request, $membership)) {
            $this->signOut($request);
            abort(401);
        }

        if ($context?->scope === ScopeLevel::Platform && ! $user->hasTwoFactor() && ! $setup) {
            abort(403, __('auth.two_factor_required'));
        }

        $previous = $this->tenancy->current();

        if ($context !== null) {
            // On a school address the host already chose the school; the membership adds the person.
            $base = $previous ?? $context;
            $this->tenancy->begin($base->withUser($user->id, $impersonation?->impersonator_id));
            $request->attributes->set('vidyamesh.membership', $membership);
            $this->active->set($membership);
        }

        try {
            // A school may require two-step sign-in for chosen roles.
            if ($context !== null && ! $setup && ! $user->hasTwoFactor() && $this->permissions->requiresTwoFactor()) {
                abort(403, __('auth.two_factor_required_by_role'));
            }

            return $next($request);
        } finally {
            if ($context !== null) {
                $this->active->set(null);
                $this->tenancy->restore($previous);
            }
        }
    }

    /** The support session this browser is in, if any. One that has ended signs the browser out. */
    private function impersonation(Request $request): ?Impersonation
    {
        $id = $request->hasSession() ? $request->session()->get(SignIn::SESSION_IMPERSONATION) : null;

        if (! is_int($id)) {
            return null;
        }

        $session = $this->impersonations->running($id);

        if ($session === null) {
            $this->signOut($request);
            abort(401, __('auth.impersonation.ended'));
        }

        return $session;
    }

    private function membershipFor(Request $request, User $user, bool $personal): ?Membership
    {
        $context = $this->tenancy->current();

        if ($context !== null) {
            $memberships = $this->users->membershipsIn($user, $context);

            if ($memberships->isEmpty()) {
                abort(403, __('auth.no_access'));
            }

            $chosen = $request->hasSession() ? $request->session()->get(SignIn::SESSION_MEMBERSHIP) : null;

            return $memberships->firstWhere('id', $chosen) ?? $memberships->first();
        }

        if (! ClientContext::isAppHost($request)) {
            abort(404);
        }

        $schoolId = $request->header('X-School');

        if ($schoolId === null || $schoolId === '') {
            if ($personal) {
                return null;
            }

            abort(400, 'Choose a school: send its ID in the X-School header.');
        }

        $school = $this->users->schoolByPublicId((string) $schoolId);

        $membership = $school === null ? null : $this->users->memberships($user)->first(
            fn (Membership $m): bool => $m->organization_id === $school->organization_id
                && ($m->school_id === $school->id || ($m->school_id === null && $m->member_type === MemberType::Organization)),
        );

        if ($membership === null) {
            abort(403, __('auth.no_access'));
        }

        // An organization member entering one school works inside that school.
        if ($membership->school_id === null) {
            $membership->setAttribute('school_id', $school->id);
        }

        return $membership;
    }

    private function deviceIsActive(Request $request, User $user): bool
    {
        $token = $user->currentAccessToken();

        if ($token instanceof AccessToken) {
            if ($token->user_device_id === null) {
                return false;
            }

            $device = $this->devices->active($token->user_device_id, $user);

            if ($device === null) {
                return false;
            }

            $this->devices->seen($device, $request->ip());
            $this->renew($token);

            return true;
        }

        if (! $request->hasSession()) {
            return false;
        }

        $deviceId = $request->session()->get(SignIn::SESSION_DEVICE);
        $device = is_int($deviceId) ? $this->devices->active($deviceId, $user) : null;

        // A session is valid only on the address it was started on.
        if ($device === null || $device->host !== $request->getHost()) {
            return false;
        }

        $this->devices->seen($device, $request->ip());

        return true;
    }

    /** Tokens last 90 days from their last use. Extended at most once a day. */
    private function renew(AccessToken $token): void
    {
        $days = (int) config('identity.token_days');

        if ($token->expires_at !== null && $token->expires_at->lt(now()->addDays($days - 1))) {
            $token->forceFill(['expires_at' => now()->addDays($days)])->save();
        }
    }

    private function withinIdleLimit(Request $request, Membership $membership): bool
    {
        if (! $request->hasSession() || $request->user()?->currentAccessToken() instanceof AccessToken) {
            return true;
        }

        $session = $request->session();
        $last = (int) $session->get(SignIn::SESSION_ACTIVITY, 0);
        $limit = $membership->member_type === MemberType::Guardian ? self::GUARDIAN_IDLE_MINUTES : self::STAFF_IDLE_MINUTES;

        if ($last > 0 && now()->getTimestamp() - $last > $limit * 60) {
            return false;
        }

        $session->put(SignIn::SESSION_ACTIVITY, now()->getTimestamp());

        return true;
    }

    private function signOut(Request $request): void
    {
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
        }
    }
}
