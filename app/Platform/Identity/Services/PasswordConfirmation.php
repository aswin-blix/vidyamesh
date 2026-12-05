<?php

namespace App\Platform\Identity\Services;

use App\Platform\Identity\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Asks for the person's password again before a sensitive change: their own sign-in
 * settings, or bank details (document 17; decision 79). Wrong answers count towards
 * the same lockout as signing in.
 */
final class PasswordConfirmation
{
    public function __construct(private readonly Lockout $lockout) {}

    /** @throws ValidationException under $field when the password is wrong or the login is locked */
    public function confirm(User $user, string $password, string $field = 'password'): void
    {
        $key = (string) ($user->email ?? $user->mobile);
        $seconds = $this->lockout->secondsLocked($key);

        if ($seconds > 0) {
            throw ValidationException::withMessages([$field => __('auth.locked', ['minutes' => (int) ceil($seconds / 60)])])->status(429);
        }

        if ($user->password === null || ! Hash::check($password, $user->password)) {
            $this->lockout->fail($key);

            throw ValidationException::withMessages([$field => __('auth.password_wrong')]);
        }
    }
}
