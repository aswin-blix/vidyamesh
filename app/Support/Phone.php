<?php

namespace App\Support;

/** Indian mobile numbers, stored as +91 followed by ten digits. */
final class Phone
{
    /** Returns the number as +91XXXXXXXXXX, or null if it is not a valid Indian mobile number. */
    public static function normalize(?string $input): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $input) ?? '';

        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9]\d{9}$/', $digits) === 1 ? '+91'.$digits : null;
    }

    /** +91 98XXX XX210: enough for the owner to recognise it, not enough to copy it. */
    public static function mask(?string $mobile): ?string
    {
        if ($mobile === null || strlen($mobile) < 6) {
            return $mobile;
        }

        return substr($mobile, 0, 5).str_repeat('X', strlen($mobile) - 8).substr($mobile, -3);
    }
}
