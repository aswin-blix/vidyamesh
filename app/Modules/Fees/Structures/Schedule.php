<?php

namespace App\Modules\Fees\Structures;

use App\Modules\Fees\Enums\InstallmentSchedule;
use App\Modules\SchoolSetup\Models\AcademicYear;
use App\Modules\SchoolSetup\Models\Term;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

/**
 * Splits a fee head's amount for the year into installments (decision 112): one for the year, one
 * per term of the academic year, per quarter or per month from the year's first day. Each is due
 * on the given day of the month its period starts in. Each installment is rounded down to the
 * rupee and the remainder goes to the last (document 10, Section 3.7).
 */
final class Schedule
{
    /**
     * @return list<array{label: string, period_start: string, period_end: string, due_on: string, amount: string}>
     */
    public static function installments(AcademicYear $year, InstallmentSchedule $schedule, string $amount, int $dueDay): array
    {
        $periods = self::periods($year, $schedule);
        $total = BigDecimal::of($amount);
        $count = count($periods);
        $each = $total->dividedBy($count, 0, RoundingMode::Down);
        if ($each->isZero()) {
            throw ValidationException::withMessages(['amount' => __('fees.amount_too_small', ['count' => $count])]);
        }
        $last = $total->minus($each->multipliedBy($count - 1));

        $rows = [];
        foreach ($periods as $i => [$label, $start, $end]) {
            $rows[] = [
                'label' => $label,
                'period_start' => $start->toDateString(),
                'period_end' => $end->toDateString(),
                'due_on' => $start->startOfMonth()->addDays(min($dueDay, $start->daysInMonth) - 1)->toDateString(),
                'amount' => (string) ($i === $count - 1 ? $last : $each)->toScale(2),
            ];
        }

        return $rows;
    }

    /** @return list<array{0: string, 1: CarbonImmutable, 2: CarbonImmutable}> */
    private static function periods(AcademicYear $year, InstallmentSchedule $schedule): array
    {
        $start = $year->starts_on;
        $end = $year->ends_on;

        if ($schedule === InstallmentSchedule::Annual) {
            return [[__('fees.labels.annual'), $start, $end]];
        }

        if ($schedule === InstallmentSchedule::Terms) {
            $terms = $year->terms()->orderBy('starts_on')->get();
            if ($terms->isEmpty()) {
                throw ValidationException::withMessages(['schedule' => __('fees.no_terms', ['year' => $year->name])]);
            }

            return array_values($terms->map(fn (Term $t) => [mb_substr($t->name, 0, 40), $t->starts_on, $t->ends_on])->all());
        }

        $months = $schedule === InstallmentSchedule::Quarterly ? 3 : 1;
        $periods = [];
        for ($from = $start, $n = 1; $from->lessThanOrEqualTo($end); $from = $from->addMonthsNoOverflow($months), $n++) {
            $to = $from->addMonthsNoOverflow($months)->subDay();
            $to = $to->greaterThan($end) ? $end : $to;
            $label = $months === 3 ? __('fees.labels.quarter', ['n' => $n]) : $from->format('M Y');
            $periods[] = [$label, $from, $to];
        }

        return $periods;
    }
}
