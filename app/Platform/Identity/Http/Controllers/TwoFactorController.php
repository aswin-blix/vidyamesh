<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Access\PermissionResolver;
use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Enums\MemberType;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Services\Lockout;
use App\Platform\Identity\Services\TwoFactor;
use App\Platform\Identity\Store\LoginJournal;
use App\Platform\Identity\Store\UserDirectory;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Turning two-step sign-in on and off. Every change needs the current password. */
class TwoFactorController
{
    public function __construct(
        private readonly TwoFactor $twoFactor,
        private readonly Lockout $lockout,
        private readonly LoginJournal $journal,
    ) {}

    /** Step 1: a new secret for the authenticator app. Not active until confirmed with a code. */
    public function enable(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:200']]);

        /** @var User $user */
        $user = $request->user();
        PasswordController::confirmPassword($user, (string) $request->input('password'), $this->lockout);

        if ($user->hasTwoFactor()) {
            throw ValidationException::withMessages(['password' => __('auth.two_factor_already_enabled')]);
        }

        $secret = $this->twoFactor->newSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();

        $uri = $this->twoFactor->provisioningUri($user, $secret);

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => $uri,
            'qr_code' => $this->twoFactor->qrCode($uri),
        ]);
    }

    /** Step 2: a code from the app proves it was set up. Returns the recovery codes, shown once. */
    public function confirm(Request $request): JsonResponse
    {
        $request->validate(['code' => ['required', 'string', 'max:10']]);

        /** @var User $user */
        $user = $request->user();

        if ($user->hasTwoFactor() || $user->two_factor_secret === null
            || ! $this->twoFactor->verifyCode($user, $user->two_factor_secret, (string) $request->input('code'))) {
            throw ValidationException::withMessages(['code' => __('auth.code_invalid')]);
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_confirmed_at' => now(), 'two_factor_recovery_codes' => $codes])->save();
        $this->journal->record(LoginEventType::TwoFactorChanged, $user, details: ['change' => 'enabled']);

        return response()->json(['recovery_codes' => $codes]);
    }

    public function disable(Request $request, UserDirectory $users): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:200']]);

        /** @var User $user */
        $user = $request->user();
        PasswordController::confirmPassword($user, (string) $request->input('password'), $this->lockout);

        if (! $user->hasTwoFactor()) {
            throw ValidationException::withMessages(['password' => __('auth.two_factor_not_enabled')]);
        }

        // Platform staff must keep it, and so must anyone whose role here requires it.
        if ($users->memberships($user)->contains(fn ($m) => $m->member_type === MemberType::Platform)
            || app(PermissionResolver::class)->requiresTwoFactor()) {
            throw ValidationException::withMessages(['password' => __('auth.two_factor_required')]);
        }

        $user->forceFill(['two_factor_secret' => null, 'two_factor_confirmed_at' => null, 'two_factor_recovery_codes' => null])->save();
        $this->journal->record(LoginEventType::TwoFactorChanged, $user, details: ['change' => 'disabled']);

        return response()->json(['message' => 'Two-step sign-in is off.']);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $request->validate(['password' => ['required', 'string', 'max:200']]);

        /** @var User $user */
        $user = $request->user();
        PasswordController::confirmPassword($user, (string) $request->input('password'), $this->lockout);

        if (! $user->hasTwoFactor()) {
            throw ValidationException::withMessages(['password' => __('auth.two_factor_not_enabled')]);
        }

        $codes = $this->twoFactor->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();
        $this->journal->record(LoginEventType::TwoFactorChanged, $user, details: ['change' => 'recovery_codes']);

        return response()->json(['recovery_codes' => $codes]);
    }
}
