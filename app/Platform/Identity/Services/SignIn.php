<?php

namespace App\Platform\Identity\Services;

use App\Platform\Identity\Contracts\IdentityNotifier;
use App\Platform\Identity\Enums\DevicePlatform;
use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Exceptions\SignInRefused;
use App\Platform\Identity\Models\Impersonation;
use App\Platform\Identity\Models\Membership;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Identity\Store\Impersonations;
use App\Platform\Identity\Store\LoginJournal;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * Every way of signing in ends here: password, one-time code, two-step code,
 * and handoff from another school's address.
 *
 * Who may sign in where:
 * - a school's address: people with a membership in that school, or in its organization
 * - an organization's address: its organization-level members
 * - the admin address: platform staff
 * - the mobile app's address: anyone with at least one membership; they choose a school afterwards
 */
final class SignIn
{
    public const SESSION_DEVICE = 'identity.device_id';

    public const SESSION_MEMBERSHIP = 'identity.membership_id';

    public const SESSION_ACTIVITY = 'identity.last_activity';

    public const SESSION_IMPERSONATION = 'identity.impersonation_id';

    private const CHALLENGE = 'two_factor';

    // Compared against when no user matches, so a wrong login takes as long as a wrong password.
    private const DUMMY_HASH = '$argon2id$v=19$m=65536,t=4,p=1$TnZkaU1DNjd4Ri5lMVJaTg$fDW3M4ivKz88lXKAOOv4PceWWnn/u0YnJv4loDmiF7w';

    public function __construct(
        private readonly UserDirectory $users,
        private readonly DeviceRegistry $devices,
        private readonly LoginJournal $journal,
        private readonly Lockout $lockout,
        private readonly SignInTickets $tickets,
        private readonly TwoFactor $twoFactor,
        private readonly IdentityNotifier $notifier,
        private readonly Tenancy $tenancy,
    ) {}

    /**
     * The memberships that let this user in at this address.
     *
     * @return Collection<int, Membership>
     */
    public function membershipsHere(User $user, Request $request): Collection
    {
        $context = $this->tenancy->current();

        if ($context === null) {
            // The mobile app's address: any school the person belongs to.
            return ClientContext::isAppHost($request) ? $this->users->memberships($user)->toBase() : collect();
        }

        return $this->users->membershipsIn($user, $context)->toBase();
    }

    /**
     * Check a login and password. Returns the finished sign-in, or a two-step challenge.
     *
     * @param  array<string, mixed>  $device
     * @return array<string, mixed>
     */
    public function withPassword(Request $request, string $login, string $password, array $device): array
    {
        $key = UserDirectory::normalizeLogin($login) ?? mb_strtolower(trim($login));
        $this->refuseIfLocked($key);

        $user = $this->users->findByLogin($login);
        $valid = Hash::check($password, $user->password ?? self::DUMMY_HASH)
            && $user !== null
            && $user->isActive()
            && $this->membershipsHere($user, $request)->isNotEmpty();

        if (! $valid) {
            $this->failed($key, $user, 'password');

            throw SignInRefused::invalid();
        }

        if (Hash::needsRehash((string) $user->password)) {
            $user->forceFill(['password' => $password])->save();
        }

        return $this->passedFirstFactor($request, $user, $key, 'password', $device);
    }

    /**
     * Check a one-time code. Returns the finished sign-in, or a two-step challenge.
     *
     * @param  array<string, mixed>  $device
     * @return array<string, mixed>
     */
    public function withOneTimeCode(Request $request, OneTimeCodes $codes, string $mobile, string $code, array $device): array
    {
        $this->refuseIfLocked($mobile, 'code');

        $user = $this->users->findByLogin($mobile);
        $valid = $codes->verify($mobile, $code)
            && $user !== null
            && $user->isActive()
            && $this->membershipsHere($user, $request)->isNotEmpty();

        if (! $valid) {
            $this->failed($mobile, $user, 'otp', 'code');

            throw SignInRefused::code();
        }

        if ($user->mobile_verified_at === null) {
            $user->forceFill(['mobile_verified_at' => now()])->save();
        }

        return $this->passedFirstFactor($request, $user, $mobile, 'otp', $device);
    }

    /**
     * Finish a sign-in that is waiting for its two-step code.
     *
     * @return array<string, mixed>
     */
    public function withTwoFactor(Request $request, string $challenge, ?string $code, ?string $recoveryCode): array
    {
        $pending = $this->tickets->peek(self::CHALLENGE, $challenge);

        // The challenge belongs to the address and network it was issued on.
        if ($pending === null || $pending['host'] !== $request->getHost() || $pending['ip'] !== $request->ip()) {
            throw SignInRefused::code();
        }

        $key = (string) $pending['lockout_key'];
        $this->refuseIfLocked($key, 'code');

        $user = $this->users->find((int) $pending['user_id']);

        $valid = $user !== null && $user->isActive() && $user->two_factor_secret !== null && (
            ($code !== null && $this->twoFactor->verifyCode($user, $user->two_factor_secret, $code))
            || ($recoveryCode !== null && $this->twoFactor->useRecoveryCode($user, $recoveryCode))
        ) && $this->membershipsHere($user, $request)->isNotEmpty();

        if (! $valid) {
            $this->failed($key, $user, 'two_factor', 'code');

            throw SignInRefused::code();
        }

        $this->tickets->forget(self::CHALLENGE, $challenge);
        $this->lockout->clear($key);

        /** @var array<string, mixed> $device */
        $device = $pending['device'];

        return $this->complete($request, $user, (string) $pending['method'].'+2fa', $device);
    }

    /**
     * Start the session or issue the token. Called only after every required factor has passed.
     *
     * @param  array<string, mixed>  $device
     * @return array<string, mixed>
     */
    public function complete(Request $request, User $user, string $method, array $device): array
    {
        $memberships = $this->membershipsHere($user, $request);
        $user->forceFill(['last_login_at' => now()])->save();

        if (ClientContext::isAppHost($request)) {
            $platform = DevicePlatform::tryFrom((string) ($device['platform'] ?? '')) ?? DevicePlatform::Android;
            $row = $this->devices->register(
                $user,
                (string) ($device['name'] ?? 'Phone'),
                $platform,
                null,
                $request->ip(),
                isset($device['push_token']) ? (string) $device['push_token'] : null,
                isset($device['app_version']) ? (string) $device['app_version'] : null,
            );

            $token = $user->createToken('app', ['*'], now()->addDays((int) config('identity.token_days')));
            $token->accessToken->forceFill(['user_device_id' => $row->id])->save();

            $this->journal->record(LoginEventType::Login, $user, details: ['method' => $method, 'channel' => 'app']);

            return ['token' => $token->plainTextToken, 'user' => $user, 'memberships' => $memberships];
        }

        Auth::guard('web')->login($user);
        $session = $request->session();
        $session->regenerate();

        $row = $this->devices->register($user, self::describeBrowser($request), DevicePlatform::Web, $request->getHost(), $request->ip());
        $session->put(self::SESSION_DEVICE, $row->id);
        $session->put(self::SESSION_ACTIVITY, now()->getTimestamp());

        $active = $memberships->first();
        if ($active !== null) {
            $session->put(self::SESSION_MEMBERSHIP, $active->id);
            $this->users->touch($active);
        }

        $this->journal->record(LoginEventType::Login, $user, details: ['method' => $method, 'channel' => 'web']);

        return ['user' => $user, 'memberships' => $memberships];
    }

    /**
     * A browser session as the person a support session names (decision 76), in that one
     * membership. Their last sign-in is not changed; the device carries the staff member's name.
     */
    public function asImpersonation(Request $request, Impersonation $session, Impersonations $sessions): User
    {
        $user = $this->users->find($session->user_id);
        $staff = $this->users->find($session->impersonator_id);

        if ($user === null || $staff === null || ! $user->isActive()) {
            throw SignInRefused::invalid();
        }

        Auth::guard('web')->login($user);
        $store = $request->session();
        $store->regenerate();

        $device = $this->devices->register($user, __('auth.impersonation.device', ['name' => $staff->name]), DevicePlatform::Web, $request->getHost(), $request->ip());
        $sessions->attachDevice($session, $device);

        $store->put(self::SESSION_DEVICE, $device->id);
        $store->put(self::SESSION_ACTIVITY, now()->getTimestamp());
        $store->put(self::SESSION_MEMBERSHIP, $session->membership_id);
        $store->put(self::SESSION_IMPERSONATION, $session->id);

        $this->journal->record(LoginEventType::Impersonated, $user, details: ['by' => $staff->ulid, 'session' => $session->ulid]);

        return $user;
    }

    /** Ask for a code from the authenticator app before finishing. Platform staff must have it. */
    private function needsTwoFactor(User $user): bool
    {
        return $user->hasTwoFactor();
    }

    /**
     * @param  array<string, mixed>  $device
     * @return array<string, mixed>
     */
    private function passedFirstFactor(Request $request, User $user, string $lockoutKey, string $method, array $device): array
    {
        if (! $this->needsTwoFactor($user)) {
            $this->lockout->clear($lockoutKey);

            return $this->complete($request, $user, $method, $device);
        }

        $challenge = $this->tickets->issue(self::CHALLENGE, [
            'user_id' => $user->id,
            'method' => $method,
            'device' => $device,
            'host' => $request->getHost(),
            'ip' => $request->ip(),
            'lockout_key' => $lockoutKey,
        ], (int) config('identity.two_factor.challenge_minutes') * 60);

        return ['two_factor' => true, 'challenge' => $challenge];
    }

    private function refuseIfLocked(string $key, string $field = 'login'): void
    {
        $seconds = $this->lockout->secondsLocked($key);

        if ($seconds > 0) {
            throw SignInRefused::locked($seconds, $field);
        }
    }

    private function failed(string $key, ?User $user, string $method, string $field = 'login'): void
    {
        $locked = $this->lockout->fail($key);

        $this->journal->record($locked ? LoginEventType::Locked : LoginEventType::Failed, $user, $key, ['method' => $method]);

        if ($locked && $user !== null) {
            $this->notifier->sendLockedNotice($user, (int) config('identity.lockout.minutes'));
        }

        if ($locked) {
            throw SignInRefused::locked((int) config('identity.lockout.minutes') * 60, $field);
        }
    }

    public static function describeBrowser(Request $request): string
    {
        $agent = (string) $request->userAgent();

        $browser = match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Browser',
        };

        $system = match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone'), str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => null,
        };

        return $system === null ? $browser : "{$browser} on {$system}";
    }

    /** True if this context is the platform console, where two-step sign-in is required. */
    public function isPlatformScope(): bool
    {
        return $this->tenancy->current()?->scope === ScopeLevel::Platform;
    }
}
