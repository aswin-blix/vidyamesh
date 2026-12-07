<?php

namespace App\Modules\Students\Support;

/**
 * A full Aadhaar number (decision 96): twelve digits, not starting with 0 or 1, the last of which
 * is a Verhoeff check digit, as UIDAI issues them. Catches nearly every mistyped digit and every
 * swap of two neighbouring digits.
 */
final class AadhaarNumber
{
    private const MULTIPLY = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [1, 2, 3, 4, 0, 6, 7, 8, 9, 5], [2, 3, 4, 0, 1, 7, 8, 9, 5, 6],
        [3, 4, 0, 1, 2, 8, 9, 5, 6, 7], [4, 0, 1, 2, 3, 9, 5, 6, 7, 8], [5, 9, 8, 7, 6, 0, 4, 3, 2, 1],
        [6, 5, 9, 8, 7, 1, 0, 4, 3, 2], [7, 6, 5, 9, 8, 2, 1, 0, 4, 3], [8, 7, 6, 5, 9, 3, 2, 1, 0, 4],
        [9, 8, 7, 6, 5, 4, 3, 2, 1, 0],
    ];

    private const PERMUTE = [
        [0, 1, 2, 3, 4, 5, 6, 7, 8, 9], [1, 5, 7, 6, 2, 8, 3, 0, 9, 4], [5, 8, 0, 3, 7, 9, 6, 1, 4, 2],
        [8, 9, 1, 6, 0, 4, 3, 5, 2, 7], [9, 4, 5, 3, 1, 2, 6, 8, 7, 0], [4, 2, 8, 6, 5, 7, 3, 9, 0, 1],
        [2, 7, 9, 3, 8, 0, 6, 4, 1, 5], [7, 0, 4, 6, 9, 1, 3, 2, 5, 8],
    ];

    private const INVERSE = [0, 4, 3, 2, 1, 5, 6, 7, 8, 9];

    /** Spaces and dashes, as the number is printed on the card, are taken out. */
    public static function digits(string $typed): string
    {
        return preg_replace('/[\s\-]/', '', $typed) ?? $typed;
    }

    public static function valid(string $digits): bool
    {
        if (preg_match('/^[2-9][0-9]{11}$/', $digits) !== 1) {
            return false;
        }
        $check = 0;
        foreach (array_reverse(str_split($digits)) as $i => $digit) {
            $check = self::MULTIPLY[$check][self::PERMUTE[$i % 8][(int) $digit]];
        }

        return $check === 0;
    }

    /** The check digit that completes eleven digits; for demo data and tests. */
    public static function checkDigit(string $eleven): int
    {
        $check = 0;
        foreach (array_reverse(str_split($eleven)) as $i => $digit) {
            $check = self::MULTIPLY[$check][self::PERMUTE[($i + 1) % 8][(int) $digit]];
        }

        return self::INVERSE[$check];
    }

    /** The keyed hash kept beside the encrypted number, to find the same number again. */
    public static function hash(string $digits): string
    {
        return hash_hmac('sha256', "aadhaar:{$digits}", (string) config('app.key'));
    }

    /** As printed on the card: 2345 6789 1234. */
    public static function format(string $digits): string
    {
        return implode(' ', str_split($digits, 4));
    }
}
