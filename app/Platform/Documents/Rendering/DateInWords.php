<?php

namespace App\Platform\Documents\Rendering;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * A date in words, as certificates print a date of birth (decision 107): "Fourteenth March Two
 * Thousand Fifteen", "चौदह मार्च दो हज़ार पंद्रह". English and Hindi, as amounts in words are
 * (decision 71); Tamil waits for a native speaker to check the rules.
 */
final class DateInWords
{
    public const LANGUAGES = AmountInWords::LANGUAGES;

    private const EN_DAYS = ['', 'First', 'Second', 'Third', 'Fourth', 'Fifth', 'Sixth', 'Seventh', 'Eighth', 'Ninth', 'Tenth',
        'Eleventh', 'Twelfth', 'Thirteenth', 'Fourteenth', 'Fifteenth', 'Sixteenth', 'Seventeenth', 'Eighteenth', 'Nineteenth', 'Twentieth',
        'Twenty First', 'Twenty Second', 'Twenty Third', 'Twenty Fourth', 'Twenty Fifth', 'Twenty Sixth', 'Twenty Seventh', 'Twenty Eighth', 'Twenty Ninth', 'Thirtieth',
        'Thirty First'];

    private const EN_MONTHS = ['', 'January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];

    private const HI_MONTHS = ['', 'जनवरी', 'फ़रवरी', 'मार्च', 'अप्रैल', 'मई', 'जून', 'जुलाई', 'अगस्त', 'सितंबर', 'अक्टूबर', 'नवंबर', 'दिसंबर'];

    /** @param  string  $date  YYYY-MM-DD */
    public static function say(string $date, string $language = 'en'): string
    {
        if (! in_array($language, self::LANGUAGES, true)) {
            throw new InvalidArgumentException("Dates in words are not available in [{$language}].");
        }
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date) ?: throw new InvalidArgumentException("[{$date}] is not a date.");
        $year = AmountInWords::number($day->year, $language);

        return $language === 'hi'
            ? AmountInWords::number($day->day, 'hi').' '.self::HI_MONTHS[$day->month].' '.$year
            : self::EN_DAYS[$day->day].' '.self::EN_MONTHS[$day->month].' '.$year;
    }
}
