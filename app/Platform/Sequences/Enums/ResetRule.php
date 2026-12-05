<?php

namespace App\Platform\Sequences\Enums;

/** When a number series starts again at 1. */
enum ResetRule: string
{
    /** One counter for ever. */
    case Never = 'never';

    /** A new counter each calendar year (IST). */
    case Yearly = 'yearly';

    /** A new counter for each period the caller names: a financial or academic year. */
    case PerPeriod = 'per_period';
}
