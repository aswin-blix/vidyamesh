<?php

namespace App\Modules\Guardians\Support;

/** An Indian mobile number as typed ("98400 12345", "+91 98400-12345", "098400 12345") and as stored (+919840012345). */
final class MobileNumber
{
    /** The stored form, or null if it is not a mobile number. */
    public static function normalize(?string $typed): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $typed) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }

        return preg_match('/^[6-9][0-9]{9}$/', $digits) === 1 ? "+91{$digits}" : null;
    }
}
