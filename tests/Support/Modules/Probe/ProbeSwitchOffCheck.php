<?php

namespace Tests\Support\Modules\Probe;

use App\Platform\Modules\Contracts\SwitchOffCheck;
use App\Platform\Modules\SwitchOffFinding;

/** The test module's check: a test says what is unfinished and what will stop. */
class ProbeSwitchOffCheck implements SwitchOffCheck
{
    public static int $unsettledPayments = 0;

    public static int $reminders = 0;

    public function blocks(): array
    {
        return self::$unsettledPayments === 0 ? [] : [new SwitchOffFinding('Payments not settled: :count', self::$unsettledPayments, '/payments')];
    }

    public function warnings(): array
    {
        return self::$reminders === 0 ? [] : [new SwitchOffFinding('Reminders that will stop: :count', self::$reminders)];
    }
}
