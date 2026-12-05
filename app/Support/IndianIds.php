<?php

namespace App\Support;

/** Format checks for Indian tax and bank identifiers (decision 79). Inputs are upper case without spaces. */
final class IndianIds
{
    private const GSTIN_ALPHABET = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    /** Upper case, spaces removed: how people type them is not how they are stored. */
    public static function clean(?string $value): ?string
    {
        $value = strtoupper((string) preg_replace('/\s+/', '', (string) $value));

        return $value === '' ? null : $value;
    }

    /** Permanent Account Number: five letters, four digits, a letter. */
    public static function isPan(string $value): bool
    {
        return preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/', $value) === 1;
    }

    /** Tax deduction Account Number: four letters, five digits, a letter. */
    public static function isTan(string $value): bool
    {
        return preg_match('/^[A-Z]{4}[0-9]{5}[A-Z]$/', $value) === 1;
    }

    /** Bank branch code: four letters, a zero, six letters or digits. */
    public static function isIfsc(string $value): bool
    {
        return preg_match('/^[A-Z]{4}0[A-Z0-9]{6}$/', $value) === 1;
    }

    /** GSTIN: state code, PAN, entity number, Z, and a check character (mod 36). */
    public static function isGstin(string $value): bool
    {
        if (preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/', $value) !== 1) {
            return false;
        }

        return $value[14] === self::gstinCheckCharacter(substr($value, 0, 14));
    }

    /** The state code a GSTIN starts with. */
    public static function gstinStateCode(string $gstin): string
    {
        return substr($gstin, 0, 2);
    }

    /** The PAN inside a GSTIN. */
    public static function gstinPan(string $gstin): string
    {
        return substr($gstin, 2, 10);
    }

    /** XXXXX1234X: the digits only, enough to recognise it. */
    public static function maskPan(?string $pan): ?string
    {
        return $pan === null ? null : 'XXXXX'.substr($pan, 5, 4).'X';
    }

    public static function gstinCheckCharacter(string $first14): string
    {
        $sum = 0;
        foreach (str_split($first14) as $i => $char) {
            $product = (int) strpos(self::GSTIN_ALPHABET, $char) * ($i % 2 === 0 ? 1 : 2);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return self::GSTIN_ALPHABET[(36 - $sum % 36) % 36];
    }
}
