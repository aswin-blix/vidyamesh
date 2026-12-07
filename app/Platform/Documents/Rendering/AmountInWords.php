<?php

namespace App\Platform\Documents\Rendering;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use InvalidArgumentException;

/**
 * Rupees in words, in the Indian system (lakh, crore): "Rupees Four Thousand Six Hundred
 * Fifty and Fifty Paise Only". English and Hindi; Tamil waits for a native check (decision 71).
 */
final class AmountInWords
{
    public const LANGUAGES = ['en', 'hi'];

    private const EN_ONES = ['', 'One', 'Two', 'Three', 'Four', 'Five', 'Six', 'Seven', 'Eight', 'Nine', 'Ten', 'Eleven', 'Twelve',
        'Thirteen', 'Fourteen', 'Fifteen', 'Sixteen', 'Seventeen', 'Eighteen', 'Nineteen'];

    private const EN_TENS = ['', '', 'Twenty', 'Thirty', 'Forty', 'Fifty', 'Sixty', 'Seventy', 'Eighty', 'Ninety'];

    /** 0 to 99 in Hindi: the names are not regular enough to build. */
    private const HI = ['शून्य', 'एक', 'दो', 'तीन', 'चार', 'पाँच', 'छह', 'सात', 'आठ', 'नौ', 'दस',
        'ग्यारह', 'बारह', 'तेरह', 'चौदह', 'पंद्रह', 'सोलह', 'सत्रह', 'अठारह', 'उन्नीस', 'बीस',
        'इक्कीस', 'बाईस', 'तेईस', 'चौबीस', 'पच्चीस', 'छब्बीस', 'सत्ताईस', 'अट्ठाईस', 'उनतीस', 'तीस',
        'इकतीस', 'बत्तीस', 'तैंतीस', 'चौंतीस', 'पैंतीस', 'छत्तीस', 'सैंतीस', 'अड़तीस', 'उनतालीस', 'चालीस',
        'इकतालीस', 'बयालीस', 'तैंतालीस', 'चवालीस', 'पैंतालीस', 'छियालीस', 'सैंतालीस', 'अड़तालीस', 'उनचास', 'पचास',
        'इक्यावन', 'बावन', 'तिरपन', 'चौवन', 'पचपन', 'छप्पन', 'सत्तावन', 'अट्ठावन', 'उनसठ', 'साठ',
        'इकसठ', 'बासठ', 'तिरसठ', 'चौंसठ', 'पैंसठ', 'छियासठ', 'सड़सठ', 'अड़सठ', 'उनहत्तर', 'सत्तर',
        'इकहत्तर', 'बहत्तर', 'तिहत्तर', 'चौहत्तर', 'पचहत्तर', 'छिहत्तर', 'सतहत्तर', 'अठहत्तर', 'उन्यासी', 'अस्सी',
        'इक्यासी', 'बयासी', 'तिरासी', 'चौरासी', 'पचासी', 'छियासी', 'सत्तासी', 'अट्ठासी', 'नवासी', 'नब्बे',
        'इक्यानवे', 'बानवे', 'तिरानवे', 'चौरानवे', 'पंचानवे', 'छियानवे', 'सत्तानवे', 'अट्ठानवे', 'निन्यानवे'];

    public static function rupees(string|int|float $amount, string $language = 'en'): string
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new InvalidArgumentException("Amounts in words are not available in [{$language}].");
        }

        $value = BigDecimal::of((string) $amount)->toScale(2, RoundingMode::HalfUp)->abs();
        $rupees = $value->toScale(0, RoundingMode::Down)->toBigInteger()->toInt();
        $paise = $value->getUnscaledValue()->mod(100)->toInt();
        $words = fn (int $n) => $language === 'hi' ? self::hindi($n) : self::english($n);

        if ($language === 'hi') {
            $text = 'रुपये '.$words($rupees).($paise > 0 ? ' और '.$words($paise).' पैसे' : '').' मात्र';
        } else {
            $text = 'Rupees '.($rupees === 0 ? 'Zero' : $words($rupees)).($paise > 0 ? ' and '.$words($paise).' Paise' : '').' Only';
        }

        return $text;
    }

    /** A whole number in words, such as a year in a date in words: "Two Thousand Fifteen". */
    public static function number(int $n, string $language = 'en'): string
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new InvalidArgumentException("Numbers in words are not available in [{$language}].");
        }

        return $language === 'hi' ? self::hindi($n) : ($n === 0 ? 'Zero' : self::english($n));
    }

    private static function english(int $n): string
    {
        return self::indian($n, fn (int $small) => self::englishSmall($small), ['Hundred', 'Thousand', 'Lakh', 'Crore']);
    }

    private static function hindi(int $n): string
    {
        return $n === 0 ? self::HI[0] : self::indian($n, fn (int $small) => self::HI[$small], ['सौ', 'हज़ार', 'लाख', 'करोड़']);
    }

    /**
     * Splits a number the Indian way: crores, lakhs, thousands, hundreds, and the rest.
     *
     * @param  callable(int): string  $small  words for 1 to 99
     * @param  array{0: string, 1: string, 2: string, 3: string}  $units  hundred, thousand, lakh, crore
     */
    private static function indian(int $n, callable $small, array $units): string
    {
        $parts = [];
        $crore = intdiv($n, 10_000_000);
        $n %= 10_000_000;

        if ($crore > 0) {
            $parts[] = self::indian($crore, $small, $units).' '.$units[3];
        }

        foreach ([[100_000, $units[2]], [1_000, $units[1]], [100, $units[0]]] as [$size, $unit]) {
            $count = intdiv($n, $size);
            $n %= $size;
            if ($count > 0) {
                $parts[] = $small($count).' '.$unit;
            }
        }

        if ($n > 0) {
            $parts[] = $small($n);
        }

        return implode(' ', $parts);
    }

    private static function englishSmall(int $n): string
    {
        if ($n < 20) {
            return self::EN_ONES[$n];
        }

        return trim(self::EN_TENS[intdiv($n, 10)].' '.self::EN_ONES[$n % 10]);
    }
}
