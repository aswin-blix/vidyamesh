<?php

namespace App\Platform\Identity\Exceptions;

use Illuminate\Validation\ValidationException;

/**
 * Builds the replies for a refused sign-in. Wrong details, an unknown login,
 * and no membership at this address all get the same reply, so the screen
 * never confirms that an account exists.
 */
final class SignInRefused
{
    public static function invalid(string $field = 'login'): ValidationException
    {
        return ValidationException::withMessages([$field => __('auth.failed')]);
    }

    public static function locked(int $seconds, string $field = 'login'): ValidationException
    {
        return ValidationException::withMessages([
            $field => __('auth.locked', ['minutes' => (int) ceil($seconds / 60)]),
        ])->status(429);
    }

    public static function code(string $field = 'code'): ValidationException
    {
        return ValidationException::withMessages([$field => __('auth.code_invalid')]);
    }

    public static function throttled(int $seconds, string $field = 'mobile'): ValidationException
    {
        return ValidationException::withMessages([
            $field => __('auth.throttled', ['seconds' => $seconds]),
        ])->status(429);
    }
}
