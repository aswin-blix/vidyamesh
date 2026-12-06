<?php

namespace App\Modules\SchoolSetup\Calendar;

use App\Modules\SchoolSetup\Models\AcademicYear;
use Carbon\CarbonImmutable;

/**
 * The holidays that fall on the same date every year, offered to a school in one step
 * (decision 91): the national days and Tamil Nadu's fixed-date holidays. Festivals that move
 * with the lunar calendar are left out; their dates are announced each year.
 */
final class UsualHolidays
{
    /** @var array<string, array{0: string, 1: string}> key => [title, month-day] */
    private const HOLIDAYS = [
        'republic_day' => ['Republic Day', '01-26'],
        'tamil_new_year' => ['Tamil New Year', '04-14'],
        'may_day' => ['May Day', '05-01'],
        'independence_day' => ['Independence Day', '08-15'],
        'gandhi_jayanti' => ['Gandhi Jayanti', '10-02'],
        'christmas' => ['Christmas', '12-25'],
    ];

    /**
     * Those that fall inside the year, in date order. The key carries the date's year, so a
     * year longer than twelve months offers a holiday twice.
     *
     * @return list<array{key: string, title: string, date: string}>
     */
    public static function in(AcademicYear $year): array
    {
        $found = [];
        foreach (range($year->starts_on->year, $year->ends_on->year) as $calendarYear) {
            foreach (self::HOLIDAYS as $key => [$title, $day]) {
                $date = CarbonImmutable::parse("{$calendarYear}-{$day}");
                if ($date->betweenIncluded($year->starts_on, $year->ends_on)) {
                    $found[] = ['key' => "{$key}_{$calendarYear}", 'title' => $title, 'date' => $date->toDateString()];
                }
            }
        }
        usort($found, fn (array $a, array $b) => [$a['date'], $a['key']] <=> [$b['date'], $b['key']]);

        return $found;
    }
}
