<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Identity\Enums\ImpersonationEnd;
use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Http\Requests\DeviceFields;
use App\Platform\Identity\Http\Requests\OtpRequest;
use App\Platform\Identity\Http\Requests\OtpVerifyRequest;
use App\Platform\Identity\Http\Requests\PasswordLoginRequest;
use App\Platform\Identity\Http\Requests\TwoFactorChallengeRequest;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\ClientContext;
use App\Platform\Identity\Services\OneTimeCodes;
use App\Platform\Identity\Services\SignIn;
use App\Platform\Identity\Store\AccessToken;
use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Identity\Store\Impersonations;
use App\Platform\Identity\Store\LoginJournal;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Enums\ScopeLevel;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function __construct(private readonly SignIn $signIn) {}

    public function password(PasswordLoginRequest $request): JsonResponse
    {
        $result = $this->signIn->withPassword($request, (string) $request->input('login'), (string) $request->input('password'), DeviceFields::from($request));

        return $this->signedIn($request, $result);
    }

    public function requestCode(OtpRequest $request, OneTimeCodes $codes, UserDirectory $users, Tenancy $tenancy, LoginJournal $journal): JsonResponse
    {
        $mobile = $request->mobile();
        $context = $tenancy->current();

        // Platform staff sign in with a password and two-step code, never a text message.
        $allowedHere = $context?->scope !== ScopeLevel::Platform && ($context !== null || ClientContext::isAppHost($request));
        $user = $allowedHere ? $users->findByLogin($mobile) : null;
        $eligible = $user !== null && $user->isActive() && $this->signIn->membershipsHere($user, $request)->isNotEmpty();

        $tenantKey = $context === null ? 'app' : 'org:'.$context->organizationId.':school:'.($context->schoolId ?? '-');
        $sent = $codes->request($mobile, (string) $request->ip(), $tenantKey, $eligible);

        $journal->record($sent ? LoginEventType::OtpRequested : LoginEventType::OtpRefused, $user, $mobile);

        // The same reply whether or not the number is registered.
        return response()->json(['message' => __('auth.otp_sent'), 'resend_after' => (int) config('identity.otp.resend_seconds')]);
    }

    public function verifyCode(OtpVerifyRequest $request, OneTimeCodes $codes): JsonResponse
    {
        $result = $this->signIn->withOneTimeCode($request, $codes, $request->mobile(), (string) $request->input('code'), DeviceFields::from($request));

        return $this->signedIn($request, $result);
    }

    public function twoFactor(TwoFactorChallengeRequest $request): JsonResponse
    {
        $result = $this->signIn->withTwoFactor(
            $request,
            (string) $request->input('challenge'),
            $request->filled('code') ? (string) $request->input('code') : null,
            $request->filled('recovery_code') ? (string) $request->input('recovery_code') : null,
        );

        return $this->signedIn($request, $result);
    }

    public function logout(Request $request, DeviceRegistry $devices, LoginJournal $journal): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $token = $user->currentAccessToken();

        if ($token instanceof AccessToken) {
            $device = $token->user_device_id === null ? null : $devices->active($token->user_device_id, $user);
            $device === null ? $token->delete() : $devices->revoke($device);
        } else {
            // Signing out of a support session ends it (decision 76).
            $impersonation = $request->session()->get(SignIn::SESSION_IMPERSONATION);
            $session = is_int($impersonation) ? app(Impersonations::class)->find($impersonation) : null;
            if ($session !== null) {
                app(Impersonations::class)->end($session, ImpersonationEnd::SignOut);
            }

            $deviceId = $request->session()->get(SignIn::SESSION_DEVICE);
            $device = is_int($deviceId) ? $devices->active($deviceId, $user) : null;

            if ($device !== null) {
                $devices->revoke($device);
            }

            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        $journal->record(LoginEventType::Logout, $user);

        return response()->json(['message' => 'Signed out.']);
    }
}
