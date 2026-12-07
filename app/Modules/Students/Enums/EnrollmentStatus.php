<?php

namespace App\Modules\Students\Enums;

/** A student's standing in one academic year (decisions 90, 106, 108). */
enum EnrollmentStatus: string
{
    /** Studying in the class this year; the only status whose year details can change. */
    case Enrolled = 'enrolled';
    /** Finished the year and went up to the next class (the next year's enrollment is linked). */
    case Promoted = 'promoted';
    /** Finished the year and stays in the same class next year. */
    case Detained = 'detained';
    /** Finished the year in the school's last class: passed out (decision 108). */
    case Completed = 'completed';
    case Withdrawn = 'withdrawn';
    case TransferredOut = 'transferred_out';
    // An admission taken back, as when an import is rolled back (decision 104), or a promotion
    // taken back (decision 108); left out of everything.
    case Cancelled = 'cancelled';

    /**
     * Those in the class for the year, as its lists show them: studying, or decided at its end.
     *
     * @return list<string>
     */
    public static function inClass(): array
    {
        return [self::Enrolled->value, self::Promoted->value, self::Detained->value, self::Completed->value];
    }
}
