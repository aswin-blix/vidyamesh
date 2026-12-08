<?php

namespace App\Modules\Fees\Support;

use Carbon\CarbonImmutable;

/**
 * Today in India, as a date (decision 117): due dates and accrual dates are date-only and read as
 * midnight UTC, so today must be too, or a due owed today compares as tomorrow.
 */
final class FeeDay
{
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::parse(CarbonImmutable::now('Asia/Kolkata')->toDateString());
    }
}
