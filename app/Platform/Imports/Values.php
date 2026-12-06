<?php

namespace App\Platform\Imports;

use App\Platform\Imports\Enums\ColumnType;
use Brick\Math\BigDecimal;
use Brick\Math\Exception\MathException;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Reads a cell as a column's type, forgivingly (decision 84; document 11, Section 6).
 * Returns the normalised value, null for an empty cell, or throws with the message to show.
 */
final class Values
{
    private const ROMAN = ['i' => 1, 'ii' => 2, 'iii' => 3, 'iv' => 4, 'v' => 5, 'vi' => 6, 'vii' => 7, 'viii' => 8, 'ix' => 9, 'x' => 10, 'xi' => 11, 'xii' => 12];

    /** Words that come before a class or level and say nothing: "Class 6", "Std VI", "Grade 6". */
    private const FILLER = ['class', 'std', 'standard', 'grade', 'form', 'the'];

    public static function read(ImportColumn $column, mixed $raw): mixed
    {
        if ($raw === null || (is_string($raw) && trim($raw) === '')) {
            return null;
        }

        $text = is_string($raw) ? trim(preg_replace('/\s+/u', ' ', $raw) ?? $raw) : $raw;

        return match ($column->type) {
            ColumnType::Text, ColumnType::Lookup => self::text($text, $column->maxLength),
            ColumnType::Integer => self::integer($text),
            ColumnType::Decimal => self::decimal($text),
            ColumnType::Date => self::date($text),
            ColumnType::Mobile => self::mobile($text),
            ColumnType::Email => self::email($text),
            ColumnType::YesNo => self::yesNo($text),
            ColumnType::Choice => self::choice($text, $column->options),
        };
    }

    /** A form of a choice or a name that ignores case, spacing, filler words and Roman numerals. */
    public static function comparable(string $text): string
    {
        $words = preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $words = array_values(array_filter($words, fn (string $w) => ! in_array($w, self::FILLER, true)));

        return implode(' ', array_map(fn (string $w) => (string) (self::ROMAN[$w] ?? $w), $words));
    }

    private static function text(mixed $value, int $max): string
    {
        $text = is_float($value) && floor($value) === $value ? (string) (int) $value : (string) $value;
        if (mb_strlen($text) > $max) {
            throw new InvalidArgumentException(__('imports.value.too_long', ['max' => $max]));
        }

        return $text;
    }

    private static function integer(mixed $value): int
    {
        $text = str_replace([',', ' '], '', (string) $value);
        if (! preg_match('/^-?\d+(\.0+)?$/', $text)) {
            throw new InvalidArgumentException(__('imports.value.integer'));
        }

        return (int) $text;
    }

    /** Amounts stay decimal strings: "12,500", "₹ 12500.5" and 12500.5 all read as "12500.50". */
    private static function decimal(mixed $value): string
    {
        $text = str_replace([',', ' ', '₹', 'Rs.', 'Rs', 'INR'], '', is_float($value) ? sprintf('%.6F', $value) : (string) $value);
        try {
            $number = BigDecimal::of($text);
        } catch (MathException) {
            throw new InvalidArgumentException(__('imports.value.decimal'));
        }
        if ($number->getScale() > 2 && ! $number->isEqualTo($number->toScale(2, RoundingMode::Down))) {
            throw new InvalidArgumentException(__('imports.value.decimal_places'));
        }

        return (string) $number->toScale(2, RoundingMode::Unnecessary);
    }

    /** DD/MM/YYYY, DD-MM-YYYY, DD.MM.YY, YYYY-MM-DD or an Excel serial number; never MM/DD. */
    private static function date(mixed $value): string
    {
        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d{4,5}(\.\d+)?$/', $value))) {
            $serial = (int) floor((float) $value);
            // Excel counts days from 30/12/1899 (its 1900 leap-year bug folded in).
            if ($serial >= 1 && $serial <= 2958465) {
                return CarbonImmutable::parse('1899-12-30')->addDays($serial)->toDateString();
            }
        }

        $text = (string) $value;
        if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})$/', $text, $m)) {
            [$year, $month, $day] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{2}|\d{4})$/', $text, $m)) {
            [$day, $month, $year] = [(int) $m[1], (int) $m[2], (int) $m[3]];
            if (strlen($m[3]) === 2) {
                // Two-digit years: up to next year's are this century, the rest the last.
                $year += $year <= ((int) CarbonImmutable::now('Asia/Kolkata')->format('y') + 1) ? 2000 : 1900;
            }
        } else {
            throw new InvalidArgumentException(__('imports.value.date'));
        }

        if (! checkdate($month, $day, $year)) {
            throw new InvalidArgumentException(__('imports.value.date'));
        }

        return sprintf('%04d-%02d-%02d', $year, $month, $day);
    }

    /** Ten digits starting 6 to 9; +91, 91 and a leading 0 are dropped. */
    private static function mobile(mixed $value): string
    {
        $digits = preg_replace('/\D/', '', is_float($value) ? sprintf('%.0F', $value) : (string) $value) ?? '';
        if (strlen($digits) === 12 && str_starts_with($digits, '91')) {
            $digits = substr($digits, 2);
        } elseif (strlen($digits) === 11 && str_starts_with($digits, '0')) {
            $digits = substr($digits, 1);
        }
        if (! preg_match('/^[6-9]\d{9}$/', $digits)) {
            throw new InvalidArgumentException(__('imports.value.mobile'));
        }

        return $digits;
    }

    private static function email(mixed $value): string
    {
        $email = mb_strtolower((string) $value);
        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException(__('imports.value.email'));
        }

        return $email;
    }

    private static function yesNo(mixed $value): bool
    {
        $text = mb_strtolower(trim((string) $value));

        return match (true) {
            in_array($text, ['yes', 'y', 'true', '1', 'हाँ', 'ஆம்'], true) => true,
            in_array($text, ['no', 'n', 'false', '0', 'नहीं', 'இல்லை'], true) => false,
            default => throw new InvalidArgumentException(__('imports.value.yes_no')),
        };
    }

    /** @param  array<int|string, list<string>>  $options */
    private static function choice(mixed $value, array $options): string
    {
        $given = self::comparable((string) $value);
        foreach ($options as $stored => $others) {
            foreach ([(string) $stored, ...$others] as $form) {
                if (self::comparable($form) === $given) {
                    return (string) $stored;
                }
            }
        }

        throw new InvalidArgumentException(__('imports.value.choice', ['choices' => implode(', ', array_keys($options))]));
    }
}
