<?php

namespace App\Modules\Fees\Plans;

use App\Modules\Fees\Enums\ConcessionMode;
use App\Modules\Fees\Enums\FeeHeadKind;
use App\Modules\Fees\Enums\PlanBasis;
use App\Modules\Fees\Models\FeeStructureItem;
use App\Modules\Fees\Models\StudentConcession;
use App\Modules\Fees\Models\StudentFeeOption;
use App\Modules\Fees\Models\StudentFeePlan;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a student is charged for each installment of their fee plans (decision 113; document 10,
 * Section 3.2). The one place this is worked out: the student's fees screen shows it, and the
 * demands (M3) will be raised from it.
 *
 * An installment belongs to the plan whose days hold the day it accrues (its period's first day).
 * Under a plan from the student's first day, a part-year (pro-rated) recurring head is charged by
 * month, counting the joining month in full: nothing for a period over before that month, and for
 * a period that month falls in, the months from it to the period's end over the months of the
 * period, rounded to the rupee, half up. Other heads are charged in full. An optional head is
 * charged only while the student takes it; taken from the first day, it is charged as above,
 * taken later, from the installments that accrue from then.
 *
 * Approved concessions (decision 114; document 10, Section 3.3) then reduce each installment they
 * cover, except deposits: fixed amounts first, then percentages of what is left, each rounded to
 * the rupee, half up; never below nothing.
 */
final class PlanCharges
{
    public const CHARGED = 'charged';

    public const PRO_RATA = 'pro_rata';

    public const BEFORE_JOINING = 'before_joining';

    public const NOT_TAKEN = 'not_taken';

    public const BEFORE_PLAN = 'before_plan';

    public const AFTER_PLAN = 'after_plan';

    /**
     * @param  Collection<int, StudentFeePlan>  $plans  with structure.items.head
     * @param  Collection<int, StudentFeeOption>  $options  the student's, any key
     * @param  iterable<StudentConcession>  $concessions  the student's; only approved ones count
     * @return list<array{plan: StudentFeePlan, item: FeeStructureItem, amount: string, reason: string, months: ?array{0: int, 1: int}, concession: string, concessions: array<int, string>, net: string}>
     */
    public static function lines(EnrollmentFacts $student, Collection $plans, Collection $options, iterable $concessions = []): array
    {
        $concessions = collect($concessions)->sortBy(fn (StudentConcession $c) => [$c->mode === ConcessionMode::Fixed ? 0 : 1, $c->id])->values();
        $options = $options->keyBy('fee_head_id');
        $lines = [];

        foreach ($plans as $plan) {
            if ($plan->isVoid()) {
                continue;
            }
            foreach ($plan->structure->items as $item) {
                [$reason, $amount, $months] = self::charge($student, $plan, $item, $options->get($item->fee_head_id));
                $each = self::concessions($item, $amount, $concessions);
                $off = self::total(array_map(fn (string $a) => ['concession' => $a], array_values($each)), 'concession');
                $lines[] = ['plan' => $plan, 'item' => $item, 'amount' => $amount, 'reason' => $reason, 'months' => $months,
                    'concession' => $off, 'concessions' => $each, 'net' => (string) BigDecimal::of($amount)->minus($off)->toScale(2)];
            }
        }

        usort($lines, fn (array $a, array $b) => [$a['item']->due_on->toDateString(), $a['item']->head->allocation_priority, $a['item']->id]
            <=> [$b['item']->due_on->toDateString(), $b['item']->head->allocation_priority, $b['item']->id]);

        return $lines;
    }

    /**
     * What the lines come to: after concessions (`net`), or before them (`amount`) or the concessions themselves.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    public static function total(array $lines, string $of = 'net'): string
    {
        return (string) array_reduce($lines, fn (BigDecimal $sum, array $l) => $sum->plus((string) $l[$of]), BigDecimal::zero())->toScale(2);
    }

    /**
     * What each approved concession takes off one installment as charged, by concession ID (the
     * demands record each one as an adjustment).
     *
     * @param  Collection<int, StudentConcession>  $concessions  fixed first
     * @return array<int, string>
     */
    private static function concessions(FeeStructureItem $item, string $charged, Collection $concessions): array
    {
        $left = BigDecimal::of($charged);
        if ($left->isZero() || ! in_array($item->head->kind, [FeeHeadKind::Recurring, FeeHeadKind::OneTime], true)) {
            return [];
        }
        $each = [];
        foreach ($concessions as $concession) {
            if (! $concession->covers($item->head, $item->period_start)) {
                continue;
            }
            $off = $concession->mode === ConcessionMode::Fixed
                ? BigDecimal::of($concession->value)
                : $left->multipliedBy($concession->value)->dividedBy(100, 0, RoundingMode::HalfUp);
            $off = BigDecimal::min($off, $left);
            $left = $left->minus($off);
            if ($off->isPositive()) {
                $each[$concession->id] = (string) $off->toScale(2);
            }
        }

        return $each;
    }

    /** @return array{0: string, 1: string, 2: ?array{0: int, 1: int}} reason, amount charged, months charged of the period's */
    private static function charge(EnrollmentFacts $student, StudentFeePlan $plan, FeeStructureItem $item, ?StudentFeeOption $option): array
    {
        $accrues = $item->period_start;
        $none = '0.00';

        if ($plan->basis === PlanBasis::Moved && $accrues->lt($plan->starts_on)) {
            return [self::BEFORE_PLAN, $none, null];
        }
        if ($plan->ends_on !== null && $accrues->gt($plan->ends_on)) {
            return [self::AFTER_PLAN, $none, null];
        }

        $fromStart = $plan->basis === PlanBasis::Joined;
        if ($item->head->is_optional) {
            if ($option === null || ($option->ends_on !== null && $accrues->gt($option->ends_on))) {
                return [self::NOT_TAKEN, $none, null];
            }
            if ($option->starts_on->gt($student->joinedOn)) {
                if ($accrues->lt($option->starts_on)) {
                    return [self::NOT_TAKEN, $none, null];
                }
                $fromStart = false;
            }
        }

        $amount = BigDecimal::of($item->amount)->toScale(2);
        if ($fromStart && $item->head->is_pro_rated && $item->head->kind === FeeHeadKind::Recurring) {
            $joined = $student->joinedOn->startOfMonth();
            if ($item->period_end->lt($joined)) {
                return [self::BEFORE_JOINING, $none, [0, self::months($item->period_start, $item->period_end)]];
            }
            if ($item->period_start->lt($joined)) {
                $all = self::months($item->period_start, $item->period_end);
                $charged = self::months($joined, $item->period_end);

                return [self::PRO_RATA, (string) $amount->multipliedBy($charged)->dividedBy($all, 0, RoundingMode::HalfUp)->toScale(2), [$charged, $all]];
            }
        }

        return [self::CHARGED, (string) $amount, null];
    }

    /** Calendar months from one day's month to another's, both counted. */
    private static function months(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return ($to->year * 12 + $to->month) - ($from->year * 12 + $from->month) + 1;
    }
}
