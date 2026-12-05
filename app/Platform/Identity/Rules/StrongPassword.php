<?php

namespace App\Platform\Identity\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * At least 10 characters, not on the common-password list, and not built from
 * the person's own mobile number, email, or name.
 */
final class StrongPassword implements ValidationRule
{
    /** @var array<string, true>|null */
    private static ?array $common = null;

    /** @param list<string> $personal the person's mobile, email, and name */
    public function __construct(private readonly array $personal = []) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $password = (string) $value;
        $lower = mb_strtolower($password);

        if (mb_strlen($password) < (int) config('identity.password.min_length')) {
            $fail(__('validation.min.string', ['attribute' => $attribute, 'min' => config('identity.password.min_length')]));

            return;
        }

        if (isset(self::common()[$lower])) {
            $fail(__('auth.password.common'));

            return;
        }

        foreach ($this->personalParts() as $item) {
            if (str_contains($lower, $item)) {
                $fail(__('auth.password.same_as_login'));

                return;
            }
        }
    }

    /**
     * The pieces of the person's details worth checking: the ten digits of a mobile
     * number, the part of an email before the @, and each word of the name.
     *
     * @return list<string>
     */
    private function personalParts(): array
    {
        $parts = [];

        foreach ($this->personal as $item) {
            $item = mb_strtolower(trim((string) $item));
            $item = preg_replace('/^\+91/', '', $item) ?? $item;
            $item = explode('@', $item)[0];

            foreach (preg_split('/[\s.\-_]+/', $item) ?: [] as $word) {
                if (mb_strlen($word) >= 4) {
                    $parts[] = $word;
                }
            }

            if (mb_strlen($item) >= 4) {
                $parts[] = $item;
            }
        }

        return array_values(array_unique($parts));
    }

    /** @return array<string, true> */
    private static function common(): array
    {
        if (self::$common === null) {
            $lines = file(resource_path('security/common-passwords.txt'), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [];
            $words = array_filter($lines, fn (string $line) => ! str_starts_with($line, '#'));
            self::$common = array_fill_keys(array_map('mb_strtolower', $words), true);
        }

        return self::$common;
    }
}
