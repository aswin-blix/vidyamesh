<?php

namespace App\Platform\Identity\Http\Controllers;

use App\Platform\Identity\Enums\LoginEventType;
use App\Platform\Identity\Http\Requests\ResetPasswordRequest;
use App\Platform\Identity\Models\User;
use App\Platform\Identity\Rules\StrongPassword;
use App\Platform\Identity\Services\Lockout;
use App\Platform\Identity\Services\PasswordResets;
use App\Platform\Identity\Services\SignIn;
use App\Platform\Identity\Store\AccessToken;
use App\Platform\Identity\Store\DeviceRegistry;
use App\Platform\Identity\Store\LoginJournal;
use App\Platform\Identity\Store\UserDirectory;
use App\Platform\Tenancy\Tenancy;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class PasswordController
{
    public function __construct(
        private readonly UserDirectory $users,
        private readonly DeviceRegistry $devices,
        private readonly LoginJournal $journal,
    ) {}

    /** Always the same reply, so the form never confirms that an account exists. */
    public function forgot(Request $request, PasswordResets $resets, SignIn $signIn, Tenancy $tenancy): JsonResponse
    {
        $request->validate(['login' => ['required', 'string', 'max:255']]);

        $login = UserDirectory::normalizeLogin((string) $request->input('login'));
        $limitKey = 'password-forgot:'.hash('sha256', (string) $login);

        $user = $login === null ? null : $this->users->findByLogin($login);
        // A reset link is sent only on an address the person can sign in at, never on the app's.
        $eligible = $user !== null && $user->isActive() && $tenancy->current() !== null
            && $signIn->membershipsHere($user, $request)->isNotEmpty()
            && ! RateLimiter::tooManyAttempts($limitKey, 3);

        if ($eligible) {
            RateLimiter::hit($limitKey, 3600);
            $resets->send($user, $request->getHost());
            $this->journal->record(LoginEventType::PasswordResetRequested, $user);
        }

        return response()->json(['message' => __('auth.reset_sent')]);
    }

    public function reset(ResetPasswordRequest $request, PasswordResets $resets, Lockout $lockout): JsonResponse
    {
        $token = (string) $request->input('token');
        $userId = $resets->userIdFor($token);
        $user = $userId === null ? null : $this->users->find($userId);

        if ($user === null || ! $user->isActive()) {
            throw ValidationException::withMessages(['token' => __('auth.reset_invalid')]);
        }

        $this->validateStrength($request, $user);

        $resets->consume($token);
        $user->forceFill(['password' => $request->input('password'), 'password_changed_at' => now()])->save();

        // Whoever knew the old password is signed out everywhere.
        $this->devices->revokeAll($user);
        foreach (array_filter([$user->mobile, $user->email]) as $login) {
            $lockout->clear($login);
        }

        $this->journal->record(LoginEventType::PasswordChanged, $user, details: ['via' => 'reset']);

        return response()->json(['message' => 'Password changed. Sign in with the new password.']);
    }

    public function change(Request $request, Lockout $lockout): JsonResponse
    {
        $request->validate([
            'current_password' => ['required', 'string', 'max:200'],
            'password' => ['required', 'string', 'max:200', 'confirmed'],
        ]);

        /** @var User $user */
        $user = $request->user();
        self::confirmPassword($user, (string) $request->input('current_password'), $lockout, 'current_password');
        $this->validateStrength($request, $user);

        $user->forceFill(['password' => $request->input('password'), 'password_changed_at' => now()])->save();

        $token = $user->currentAccessToken();
        $current = $token instanceof AccessToken ? $token->user_device_id : $request->session()->get(SignIn::SESSION_DEVICE);
        $this->devices->revokeAll($user, is_int($current) ? $current : null);

        $this->journal->record(LoginEventType::PasswordChanged, $user, details: ['via' => 'change']);

        return response()->json(['message' => 'Password changed. Other devices have been signed out.']);
    }

    /** Checks the person's own password before a sensitive change. Wrong guesses count towards the lockout. */
    public static function confirmPassword(User $user, string $password, Lockout $lockout, string $field = 'password'): void
    {
        $key = (string) ($user->email ?? $user->mobile);
        $seconds = $lockout->secondsLocked($key);

        if ($seconds > 0) {
            throw ValidationException::withMessages([$field => __('auth.locked', ['minutes' => (int) ceil($seconds / 60)])])->status(429);
        }

        if ($user->password === null || ! Hash::check($password, $user->password)) {
            $lockout->fail($key);

            throw ValidationException::withMessages([$field => __('auth.password_wrong')]);
        }
    }

    private function validateStrength(Request $request, User $user): void
    {
        Validator::make($request->only('password'), [
            'password' => [new StrongPassword(array_values(array_filter([$user->mobile, $user->email, $user->name])))],
        ])->validate();
    }
}
